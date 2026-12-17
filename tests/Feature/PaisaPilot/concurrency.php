<?php

/*
| Case C6: parallel pushes for one person get unique revisions and nothing is lost. Needs real processes, so it runs outside
| PHPUnit, only on a throwaway gate database:
|   scripts/mysql-gate/gate.sh fresh-run bash -c 'scripts/mysql-gate/gate.sh php "$GATE_DB" tests/Feature/PaisaPilot/concurrency.php'
*/

use App\PaisaPilot\Services\SyncEngine;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

require __DIR__.'/../../../vendor/autoload.php';
$app = require __DIR__.'/../../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! str_starts_with((string) DB::connection()->getDatabaseName(), 'zz_clinic_gate_')) {
    fwrite(STDERR, "Refusing to run: not a throwaway gate database.\n");
    exit(2);
}

$user = DB::table('pp_users')->insertGetId(['name' => 'Gate', 'username' => 'gate'.random_int(1000, 9999), 'password' => 'x']);
$same = (string) Str::uuid();   // one mutation also sent by every process: it must apply once
DB::disconnect();

$processes = 20;
$children = [];
for ($i = 0; $i < $processes; $i++) {
    $pid = pcntl_fork();
    if ($pid === 0) {
        DB::reconnect();
        $put = fn (string $id) => (object) ['store' => 'categories', 'id' => $id, 'op' => 'put', 'baseRev' => 0, 'data' => (object) [
            'id' => $id, 'name' => $id, 'kind' => 'expense', 'system' => false, 'archived' => false, 'createdAt' => '2026-12-01T00:00:00Z', 'updatedAt' => '2026-12-01T00:00:00Z',
        ]];
        $engine = app(SyncEngine::class);
        $a = $engine->apply($user, (object) ['mutationId' => (string) Str::uuid(), 'changes' => [$put("own-$i")]], 1);
        $b = $engine->apply($user, (object) ['mutationId' => $same, 'changes' => [$put('shared')]], 1);
        exit($a['status'] === 'applied' && in_array($b['status'], ['applied', 'duplicate'], true) ? 0 : 1);
    }
    $children[] = $pid;
}
$failed = 0;
foreach ($children as $pid) {
    pcntl_waitpid($pid, $status);
    $failed += pcntl_wexitstatus($status) === 0 ? 0 : 1;
}

DB::reconnect();
$rows = DB::table('pp_categories')->where('user_id', $user)->count();
$revs = DB::table('pp_categories')->where('user_id', $user)->distinct()->count('rev');
$head = (int) DB::table('pp_users')->where('id', $user)->value('head_rev');
$ok = $failed === 0 && $rows === $processes + 1 && $revs === $rows && $head === $rows;
echo ($ok ? 'PASS' : 'FAIL')." processes=$processes failed=$failed rows=$rows uniqueRevs=$revs headRev=$head\n";
exit($ok ? 0 : 1);
