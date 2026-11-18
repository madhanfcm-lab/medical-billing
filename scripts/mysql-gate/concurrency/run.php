<?php

// Orchestrator: php run.php <rounds>   (connection forced by scripts/mysql-gate/gate.sh php <db> ...)
// For every scenario and round: seed fresh data, release N worker processes at the same instant, collect outcomes, assert integrity.
use App\Enums\InventoryMovementType;
use App\Models\{Branch, Doctor, InventoryItem, InventoryMovement, InventoryPurchase, InventorySupplier, Organization, Patient, User, Visit, VisitConsultation, FollowUp};
use App\Services\InventoryPurchaseService;
use App\Services\InventoryStockService;
use Illuminate\Support\Facades\DB;

$app = require __DIR__.'/boot.php';
$rounds = (int) ($argv[1] ?? 3);
$only = $argv[2] ?? null;
$php = PHP_BINARY;
$failures = [];
$summary = [];

// ---- shared fixtures
$org = Organization::query()->firstOrFail();
$branch = Branch::main();
$admin = User::where('email', 'gate-admin@gate.test')->first() ?? User::factory()->create(['email' => 'gate-admin@gate.test', 'organization_id' => $org->id])->assignRole('admin');
Auth::login($admin);
$supplier = InventorySupplier::first() ?? InventorySupplier::create(['name' => 'Gate Depot', 'is_active' => true]);
DB::table('organization_specialties')->where('organization_id', $org->id)->delete();
foreach (['general_medicine'] as $k) {
    DB::table('organization_specialties')->insert(['organization_id' => $org->id, 'specialty' => $k, 'is_enabled' => true, 'source' => 'manual', 'created_at' => now(), 'updated_at' => now()]);
}
DB::table('organizations')->where('id', $org->id)->update(['specialty_state' => 'confirmed', 'primary_specialty' => 'general_medicine']);

function newItem(string $tag): InventoryItem
{
    static $n = 0;
    $n++;

    return InventoryItem::create(['sku' => 'GATE-'.getmypid().'-'.$n, 'name' => "Gate $tag $n", 'unit' => 'pcs', 'min_stock' => 0, 'cost_price' => 10, 'is_active' => true]);
}

function buy(InventoryItem $item, string $qty, string $cost, InventorySupplier $s, Branch $b): InventoryPurchase
{
    return app(InventoryPurchaseService::class)->create([
        'supplier_id' => $s->id, 'purchase_date' => today()->toDateString(),
        'lines' => [['item_id' => $item->id, 'quantity' => $qty, 'unit_cost' => $cost]],
    ], true, $b->id);
}

/** Release $n workers of $scenario at the same instant; returns their decoded results. */
function race(string $scenario, array $args, int $n): array
{
    $release = microtime(true) + 3.0;   // generous: every worker must be booted and spinning before this instant
    $procs = [];
    for ($i = 0; $i < $n; $i++) {
        $cmd = [PHP_BINARY, __DIR__.'/worker.php', $scenario, json_encode(is_callable($args) ? $args($i) : $args), (string) $release, (string) $i];
        $p = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $procs[] = [$p, $pipes];
    }
    $out = [];
    foreach ($procs as [$p, $pipes]) {
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        proc_close($p);
        $line = trim(strrchr("\n".trim($stdout), "\n") ?: '');
        $decoded = json_decode($line, true);
        $out[] = $decoded ?? ['outcome' => 'error', 'class' => 'worker-crash', 'detail' => mb_substr($stdout.$stderr, 0, 600)];
    }

    return $out;
}

function tally(array $results): array
{
    $t = ['ok' => 0, 'refused' => 0, 'error' => 0];
    foreach ($results as $r) {
        $t[$r['outcome']]++;
    }

    return $t;
}

/** Stock cache == ledger, lots == stock, no negative stock. Returns a list of problems. */
function reconcile(InventoryItem $item, Branch $b): array
{
    $p = [];
    $s = DB::table('inventory_stocks')->where('item_id', $item->id)->where('branch_id', $b->id)->first();
    $qty = DB::table('inventory_movements')->where('item_id', $item->id)->where('branch_id', $b->id)->sum('quantity');
    $val = DB::table('inventory_movements')->where('item_id', $item->id)->where('branch_id', $b->id)->sum('value_change');
    if ($s === null) {
        return ['no stock row'];
    }
    if (abs((float) $s->quantity - (float) $qty) > 0.0005) {
        $p[] = "stock qty {$s->quantity} != ledger {$qty}";
    }
    if (abs((float) $s->value - (float) $val) > 0.005) {
        $p[] = "stock value {$s->value} != ledger {$val}";
    }
    if ((float) $s->quantity < 0 || (float) $s->value < -0.005) {
        $p[] = "negative stock qty={$s->quantity} value={$s->value}";
    }
    $lots = DB::table('inventory_batches')->where('item_id', $item->id)->where('branch_id', $b->id)->sum('quantity');
    if (DB::table('inventory_batches')->where('item_id', $item->id)->where('branch_id', $b->id)->exists() && abs((float) $lots - (float) $s->quantity) > 0.0005) {
        $p[] = "lots {$lots} != stock {$s->quantity}";
    }
    // every movement's balance_after must be consistent with a replay of the ledger in id order
    $run = 0.0;
    foreach (DB::table('inventory_movements')->where('item_id', $item->id)->where('branch_id', $b->id)->orderBy('id')->get() as $m) {
        $run += (float) $m->quantity;
        if (abs($run - (float) $m->balance_after) > 0.0005) {
            $p[] = "balance_after of movement {$m->id} is {$m->balance_after}, replay says {$run}";
            break;
        }
    }

    return $p;
}

function record(string $name, array $results, array $problems, array &$summary, array &$failures, int $round, array $extra = []): void
{
    $t = tally($results);
    $errors = array_values(array_filter($results, fn ($r) => $r['outcome'] === 'error'));
    $seen = [];
    foreach ($errors as $e) {   // grouped by class+code; the first stack of each group is printed in full, never hidden
        $key = ($e['class'] ?? '?').'/'.($e['code'] ?? '?');
        $seen[$key] = ($seen[$key] ?? 0) + 1;
        if ($seen[$key] === 1) {
            echo "      ERROR $key: ".mb_substr($e['detail'] ?? '', 0, 220)."\n        stack: ".implode("\n               ", $e['trace'] ?? [])."\n";
        }
        $deadlock = ($e['code'] ?? null) === 1213 || ($e['code'] ?? null) === 1205;
        $problems[] = ($deadlock ? 'DEADLOCK/LOCK TIMEOUT ' : 'unhandled error ').$key;
    }
    $summary[$name]['rounds'] = ($summary[$name]['rounds'] ?? 0) + 1;
    foreach ($t as $k => $v) {
        $summary[$name][$k] = ($summary[$name][$k] ?? 0) + $v;
    }
    $refusals = array_unique(array_map(fn ($r) => mb_substr($r['detail'] ?? '', 0, 110), array_filter($results, fn ($r) => $r['outcome'] === 'refused')));
    echo sprintf("[%s round %d] ok=%d refused=%d error=%d %s%s\n", $name, $round, $t['ok'], $t['refused'], $t['error'], json_encode($extra), $problems ? '  PROBLEMS: '.json_encode($problems) : '  integrity OK');
    foreach ($refusals as $r) {
        echo "      refusal: $r\n";
    }
    if ($problems) {
        $failures[] = [$name, $round, $problems];
    }
}

echo '[identity] SELECT DATABASE() = '.DB::selectOne('SELECT DATABASE() d')->d."\n";

for ($round = 1; $round <= $rounds; $round++) {
    // (i) 6 concurrent returns of the same purchase line: 4 pcs each, 10 received -> at most 2 can succeed
    if (! $only || $only === 'i') {
        $item = newItem('ret');
        $p = buy($item, '10', '10', $supplier, $branch);
        $res = race('return', ['user_id' => $admin->id, 'purchase_id' => $p->id, 'qty' => '4'], 6);
        $problems = reconcile($item, $branch);
        $returned = (float) DB::table('inventory_purchase_return_items')->where('item_id', $item->id)->sum('quantity');
        $docs = DB::table('inventory_purchase_returns')->where('purchase_id', $p->id)->count();
        $nums = DB::table('inventory_purchase_returns')->where('purchase_id', $p->id)->pluck('return_number');
        if ($returned > 10.0005) { $problems[] = "returned $returned > received 10"; }
        if (tally($res)['ok'] !== 2) { $problems[] = 'expected exactly 2 successful returns (8 of 10 pcs)'; }
        if ($docs !== tally($res)['ok'] || $nums->count() !== $nums->unique()->count()) { $problems[] = "return documents $docs vs successes / duplicate numbers"; }
        record('i  6 returns of one line (4 of 10)', $res, $problems, $summary, $failures, $round, ['returned' => $returned, 'stock' => DB::table('inventory_stocks')->where('item_id', $item->id)->value('quantity')]);
    }

    // (ii) 6 concurrent reversals of ONE usage row: exactly one succeeds
    if (! $only || $only === 'ii') {
        $item = newItem('rev');
        buy($item, '20', '10', $supplier, $branch);
        $mv = app(InventoryStockService::class)->usage([['item_id' => $item->id, 'quantity' => '5']], null, 'gate', $branch->id)->first();
        $res = race('reverse', ['user_id' => $admin->id, 'movement_id' => $mv->id], 6);
        $problems = reconcile($item, $branch);
        $revs = InventoryMovement::withoutGlobalScopes()->where('reversal_of_id', $mv->id)->count();
        if ($revs !== 1 || tally($res)['ok'] !== 1) { $problems[] = "expected exactly one reversal, rows=$revs ok=".tally($res)['ok']; }
        if ((float) DB::table('inventory_stocks')->where('item_id', $item->id)->value('quantity') !== 20.0) { $problems[] = 'stock should be back to 20'; }
        record('ii 6 reversals of one usage row', $res, $problems, $summary, $failures, $round, ['reversal_rows' => $revs]);
    }

    // (iii) returns racing with usage on the same item/branch: 3 x return 4 + 3 x use 4 against 10 pcs
    if (! $only || $only === 'iii') {
        $item = newItem('mix');
        $p = buy($item, '10', '10', $supplier, $branch);
        $release = microtime(true) + 3.0;
        $specs = [];
        for ($i = 0; $i < 3; $i++) { $specs[] = ['return', ['user_id' => $admin->id, 'purchase_id' => $p->id, 'qty' => '4']]; $specs[] = ['usage', ['user_id' => $admin->id, 'item_id' => $item->id, 'branch_id' => $branch->id, 'qty' => '4']]; }
        $procs = [];
        foreach ($specs as $i => [$sc, $args]) {
            $procs[] = [$sc, proc_open([PHP_BINARY, __DIR__.'/worker.php', $sc, json_encode($args), (string) $release, (string) $i], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes), $pipes];
        }
        $res = [];
        foreach ($procs as [$sc, $pr, $pipes]) {
            $so = stream_get_contents($pipes[1]); $se = stream_get_contents($pipes[2]); proc_close($pr);
            $d = json_decode(trim(strrchr("\n".trim($so), "\n") ?: ''), true) ?? ['outcome' => 'error', 'class' => 'worker-crash', 'detail' => mb_substr($so.$se, 0, 600)];
            $d['kind'] = $sc; $res[] = $d;
        }
        $problems = reconcile($item, $branch);
        $okRet = count(array_filter($res, fn ($r) => $r['kind'] === 'return' && $r['outcome'] === 'ok'));
        $okUse = count(array_filter($res, fn ($r) => $r['kind'] === 'usage' && $r['outcome'] === 'ok'));
        $qty = (float) DB::table('inventory_stocks')->where('item_id', $item->id)->value('quantity');
        if (abs($qty - (10 - 4 * ($okRet + $okUse))) > 0.0005) { $problems[] = "stock $qty does not match 10 - 4*(returns $okRet + usages $okUse)"; }
        if ($okRet + $okUse !== 2) { $problems[] = 'expected exactly 2 of the 6 operations to succeed (4+4 of 10 pcs)'; }
        record('iii 3 returns + 3 usages, 4 pcs each of 10', $res, $problems, $summary, $failures, $round, ['returns_ok' => $okRet, 'usages_ok' => $okUse, 'stock' => $qty]);
    }

    // (iv) 8 concurrent saves/finalisations of the same visit consultation (4 final + 4 draft interleaved)
    if (! $only || $only === 'iv') {
        $patient = Patient::factory()->create();
        $doctor = Doctor::factory()->create();
        $visit = Visit::factory()->create(['patient_id' => $patient->id, 'doctor_id' => $doctor->id]);
        $res = race('consult', ['user_id' => $admin->id, 'visit_id' => $visit->id, 'final' => [true, false], 'data' => ['diagnosis' => 'Viral fever', 'follow_up_date' => today()->addDays(7)->toDateString()]], 8);
        $rows = VisitConsultation::withoutGlobalScopes()->where('visit_id', $visit->id)->get();
        $fups = FollowUp::withoutGlobalScopes()->where('visit_id', $visit->id)->count();
        $problems = [];
        if ($rows->count() !== 1) { $problems[] = 'consultation rows: '.$rows->count(); }
        if ($fups > 1) { $problems[] = "follow-ups created: $fups"; }
        record('iv 8 saves/finalisations of one consultation', $res, $problems, $summary, $failures, $round, ['rows' => $rows->count(), 'status' => $rows->first()?->status?->value, 'follow_ups' => $fups]);
    }

    // (v) 6 concurrent usages of 3 pcs from 10: 3 succeed, 3 refused, no deadlock
    if (! $only || $only === 'v') {
        $item = newItem('use');
        buy($item, '10', '10', $supplier, $branch);
        $res = race('usage', ['user_id' => $admin->id, 'item_id' => $item->id, 'branch_id' => $branch->id, 'qty' => '3'], 6);
        $problems = reconcile($item, $branch);
        if (tally($res)['ok'] !== 3) { $problems[] = 'expected exactly 3 successful usages'; }
        record('v  6 usages of 3 from 10', $res, $problems, $summary, $failures, $round, ['stock' => DB::table('inventory_stocks')->where('item_id', $item->id)->value('quantity')]);
    }
}

echo "\nSUMMARY\n".json_encode($summary, JSON_PRETTY_PRINT)."\n";
echo '[identity] SELECT DATABASE() = '.DB::selectOne('SELECT DATABASE() d')->d."\n";
echo $failures ? 'RESULT: '.count($failures)." scenario-rounds with problems\n" : "RESULT: all scenarios clean\n";
exit($failures ? 1 : 0);
