<?php

// One racing process: worker.php <scenario> <args-json> <release-microtime> <worker-no>
// Boots the app FIRST, then spin-waits until the shared release time so all workers hit the database at the same instant.
// Prints one JSON line: {outcome: ok|refused|error, detail, code, class, trace}.
use App\Models\{Branch, InventoryMovement, InventoryPurchase, User, Visit};
use App\Services\Consultation\ConsultationService;
use App\Services\Consultation\ConsultationTemplates;
use App\Services\InventoryPurchaseReturnService;
use App\Services\InventoryStockService;
use Illuminate\Validation\ValidationException;

$app = require __DIR__.'/boot.php';
[, $scenario, $argsJson, $release, $no] = $argv;
$a = json_decode($argsJson, true);

Illuminate\Support\Facades\Auth::login(User::findOrFail($a['user_id']));
$result = ['worker' => (int) $no];
while (microtime(true) < (float) $release) {
    // spin
}
$result['started_at'] = round(microtime(true) - (float) $release, 4);

try {
    switch ($scenario) {
        case 'return':
            $purchase = InventoryPurchase::withoutGlobalScopes()->findOrFail($a['purchase_id']);
            $line = $purchase->items()->first();
            $r = app(InventoryPurchaseReturnService::class)->create($purchase, [
                'return_date' => today()->toDateString(), 'reason' => 'gate race '.$no, 'lines' => [['purchase_item_id' => $line->id, 'quantity' => $a['qty']]],
            ]);
            $result['detail'] = $r->return_number;
            break;
        case 'usage':
            $rows = app(InventoryStockService::class)->usage([['item_id' => $a['item_id'], 'quantity' => $a['qty']]], null, 'gate race '.$no, $a['branch_id']);
            $result['detail'] = 'movement '.$rows->first()->id;
            break;
        case 'reverse':
            $m = InventoryMovement::withoutGlobalScopes()->findOrFail($a['movement_id']);
            $r = app(InventoryStockService::class)->reverseUsage($m, 'gate race '.$no);
            $result['detail'] = 'reversal '.$r->id;
            break;
        case 'consult':
            $visit = Visit::withoutGlobalScopes()->findOrFail($a['visit_id']);
            $tpl = app(ConsultationTemplates::class)->for(App\Enums\Specialty::GeneralMedicine);
            $r = app(ConsultationService::class)->save($visit, $tpl, $a['data'] + ['complaint' => 'w'.$no], (bool) $a['final'][(int) $no % count($a['final'])], Auth::user());
            $result['detail'] = 'consultation '.$r['consultation']->id.' follow_up='.var_export($r['follow_up'], true);
            break;
        default:
            throw new InvalidArgumentException("unknown scenario $scenario");
    }
    $result['outcome'] = 'ok';
} catch (ValidationException $e) {
    $result['outcome'] = 'refused';
    $result['detail'] = implode(' | ', array_merge(...array_values($e->errors())));
} catch (Throwable $e) {
    $result['outcome'] = 'error';
    $result['class'] = get_class($e);
    $result['code'] = $e instanceof PDOException || $e instanceof Illuminate\Database\QueryException ? ($e->errorInfo[1] ?? $e->getCode()) : $e->getCode();
    $result['detail'] = mb_substr($e->getMessage(), 0, 400);
    $result['trace'] = array_slice(array_map(fn ($f) => ($f['file'] ?? '?').':'.($f['line'] ?? '?').' '.($f['class'] ?? '').($f['type'] ?? '').($f['function'] ?? ''), array_filter($e->getTrace(), fn ($f) => isset($f['file']) && ! str_contains($f['file'], '/vendor/'))), 0, 8);
}
echo json_encode($result), "\n";
