<?php

namespace App\Services;

use App\Enums\InventoryMovementType;
use App\Models\ActivityLog;
use App\Models\Dispensing;
use App\Models\DispensingBatch;
use App\Models\DispensingLine;
use App\Models\Invoice;
use App\Models\InventoryBatch;
use App\Models\InventoryItem;
use App\Models\Medicine;
use App\Models\PatientPrescription;
use App\Models\PatientPrescriptionItem;
use App\Models\Setting;
use App\Models\User;
use App\Support\InventoryQty;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Optional pharmacy dispensing and medicine billing. A prescription RECORDS what the doctor decided and never touches stock; this service is the
 * separate step in which pharmacy staff confirm what was actually handed over:
 *
 *   dispense(): only for a FINAL prescription; for each line a whole number of prescribing units, never more than is still outstanding on that line;
 *               stock leaves through InventoryStockService (the clinic's one ledger), earliest-expiry batch first, expired batches never, and never below
 *               zero (whatever the clinic's stock setting). All lines or none: one transaction. The same confirmation sent twice is applied once.
 *   bill():     a separate action that puts a dispensing's lines on a pharmacy invoice (invoices.source = "pharmacy"). A dispensed line is billed once
 *               (unique key in the database); the consultation bill is never touched.
 *
 * Units: the prescription counts in the medicine's prescribing unit (tablet, ml ...). The stock item may count in a bigger unit (a strip): the
 * medicine's pack_size says how many prescribing units one stock unit holds. Stock leaving = quantity / pack_size, and must be an exact
 * number of thousandths, otherwise the line is refused instead of guessing.
 */
class PharmacyService
{
    public const SETTING_ENABLED = 'pharmacy_enabled';

    public function __construct(private readonly InventoryStockService $stock, private readonly InvoiceService $invoices) {}

    public function enabled(): bool
    {
        return in_array((string) Setting::get(self::SETTING_ENABLED, '0'), ['1', 'true'], true);
    }

    // ───────── what can be dispensed ─────────

    /**
     * Everything the dispensing screen needs about one prescription line.
     *
     * @return array{item: PatientPrescriptionItem, medicine: ?Medicine, stockItem: ?InventoryItem, prescribed: ?int, dispensed: int, remaining: int, available: int, price: ?string, blocked: ?string}
     */
    public function lineState(PatientPrescriptionItem $item, ?int $branchId = null): array
    {
        $medicine = $item->medicine_id ? Medicine::query()->find($item->medicine_id) : null;
        $stockItem = $medicine?->inventory_item_id ? InventoryItem::query()->find($medicine->inventory_item_id) : null;
        $prescribed = $item->quantity !== null && $item->quantity >= 1 ? (int) floor($item->quantity) : null;
        $dispensed = $this->dispensedUnits($item->id);
        $remaining = max(0, ($prescribed ?? 0) - $dispensed);

        $blocked = match (true) {
            $medicine === null => __('Not a catalogue medicine, so it cannot come from stock.'),
            $stockItem === null => __('This medicine is not linked to a stock item (the pharmacy does not stock it).'),
            ! $stockItem->is_active => __('Its stock item is switched off.'),
            $medicine->selling_price === null => __('No selling price is set for this medicine.'),
            $prescribed === null => __('The prescription states no quantity to dispense.'),
            $remaining < 1 => __('Fully dispensed.'),
            default => null,
        };

        $available = 0;
        if ($stockItem !== null && $medicine !== null) {
            $branch = $this->stock->branch($branchId);
            $available = (int) floor($this->usableStock($stockItem, $branch->id) * max(1.0, $medicine->pack_size > 0 ? $medicine->pack_size : 1.0));
        }

        return ['item' => $item, 'medicine' => $medicine, 'stockItem' => $stockItem, 'prescribed' => $prescribed, 'dispensed' => $dispensed, 'remaining' => $remaining,
            'available' => $available, 'price' => $medicine?->selling_price, 'blocked' => $blocked];
    }

    /** Units of a prescription line already handed over (all branches of the clinic). */
    public function dispensedUnits(int $itemId): int
    {
        return (int) DispensingLine::query()->where('prescription_item_id', $itemId)->sum('quantity');
    }

    /** Stock units that can be sold now at a branch: batches past their expiry date are not counted. */
    public function usableStock(InventoryItem $item, int $branchId): float
    {
        if (! $item->tracksLots()) {
            return (float) DB::table('inventory_stocks')->where('branch_id', $branchId)->where('item_id', $item->id)->value('quantity');
        }

        return (float) InventoryBatch::withoutGlobalScopes()->where('branch_id', $branchId)->where('item_id', $item->id)->where('quantity', '>', 0)
            ->where(fn ($q) => $q->whereNull('expiry_date')->orWhereDate('expiry_date', '>=', today()->toDateString()))->sum('quantity');
    }

    // ───────── dispensing ─────────

    /**
     * Confirm a dispensing.
     *
     * @param  array<int|string, array{quantity: int|string, batch_id?: int|string|null}>  $lines  prescription item id => what is handed over now
     */
    public function dispense(PatientPrescription $prescription, array $lines, string $idempotencyKey, ?string $notes = null): Dispensing
    {
        if (! $this->enabled()) {
            throw ValidationException::withMessages(['pharmacy' => __('Pharmacy dispensing is not switched on for this clinic.')]);
        }
        $idempotencyKey = trim($idempotencyKey);
        if ($idempotencyKey === '' || strlen($idempotencyKey) > 64) {
            throw ValidationException::withMessages(['pharmacy' => __('This form has expired. Reload the page and try again.')]);
        }
        $requested = [];
        foreach ($lines as $itemId => $line) {
            $qty = $line['quantity'] ?? null;
            if ($qty === null || $qty === '' || (is_string($qty) && trim($qty) === '0') || (int) $qty === 0) {
                continue;   // a line left at zero is simply not dispensed
            }
            if (! is_numeric($qty) || (string) (int) $qty !== (string) $qty && (float) $qty !== (float) (int) $qty || (int) $qty < 1) {
                throw ValidationException::withMessages(['lines.'.$itemId => __('Enter a whole number of units to dispense.')]);
            }
            $requested[(int) $itemId] = ['quantity' => (int) $qty, 'batch_id' => filled($line['batch_id'] ?? null) ? (int) $line['batch_id'] : null];
        }
        if ($requested === []) {
            throw ValidationException::withMessages(['lines' => __('Enter how much to dispense for at least one medicine.')]);
        }

        return DB::transaction(function () use ($prescription, $requested, $idempotencyKey, $notes) {
            $org = $prescription->organization_id;
            $existing = Dispensing::withoutGlobalScopes()->where('organization_id', $org)->where('idempotency_key', $idempotencyKey)->first();
            if ($existing !== null) {
                if ((int) $existing->prescription_id !== (int) $prescription->id) {
                    throw ValidationException::withMessages(['pharmacy' => __('This form has expired. Reload the page and try again.')]);
                }
                $existing->replayed = true;   // the same confirmation again (double click, retry): nothing is done twice

                return $existing;
            }

            // Every dispensing of a prescription is serialized on its row, so the "still outstanding" check below cannot race.
            $rx = PatientPrescription::withoutGlobalScope('branch')->whereKey($prescription->id)->lockForUpdate()->firstOrFail();
            if ((int) $rx->organization_id !== (int) $org) {
                throw ValidationException::withMessages(['pharmacy' => __('That prescription is not available.')]);
            }
            if (! $rx->isFinal()) {
                throw ValidationException::withMessages(['pharmacy' => $rx->isDraft() ? __('A draft prescription cannot be dispensed. The doctor has to finalize it first.') : __('This prescription has been replaced by a corrected version. Dispense the newest one.')]);
            }

            $branch = $this->stock->branch(null);
            $items = $rx->items()->get()->keyBy('id');
            $plan = [];
            $prepared = [];
            foreach ($requested as $itemId => $req) {
                $item = $items->get($itemId) ?? throw ValidationException::withMessages(['lines.'.$itemId => __('That medicine is not on this prescription.')]);
                $state = $this->lineState($item, $branch->id);
                if ($state['blocked'] !== null) {
                    throw ValidationException::withMessages(['lines.'.$itemId => $item->drug.': '.$state['blocked']]);
                }
                if ($req['quantity'] > $state['remaining']) {
                    throw ValidationException::withMessages(['lines.'.$itemId => $item->drug.': '.__('only :v1 :v2 left to dispense (prescribed :v3, already dispensed :v4).', ['v1' => $state['remaining'], 'v2' => $this->unitLabel($state['medicine']), 'v3' => $state['prescribed'], 'v4' => $state['dispensed']])]);
                }
                if ($req['quantity'] > $state['available']) {
                    throw ValidationException::withMessages(['lines.'.$itemId => $item->drug.': '.($state['available'] > 0
                        ? __('only :v1 :v2 in stock (expired stock is not counted), so :v3 cannot be dispensed.', ['v1' => $state['available'], 'v2' => $this->unitLabel($state['medicine']), 'v3' => $req['quantity']])
                        : __('out of stock (expired stock is not counted).'))]);
                }
                $milli = $this->stockMilli($req['quantity'], (float) $state['medicine']->pack_size);
                if ($milli === null) {
                    throw ValidationException::withMessages(['lines.'.$itemId => $item->drug.': '.__('that quantity does not convert to a whole amount of stock (pack size :v1). Choose another quantity.', ['v1' => $state['medicine']->pack_size])]);
                }
                $plan[$itemId] = [$state, $req, $milli];
                $prepared[] = [$state['stockItem'], $milli, []];
            }

            usort($prepared, fn ($a, $z) => $a[0]->id <=> $z[0]->id);
            $this->stock->lockAll($prepared, $branch);

            $dispensing = new Dispensing([
                'patient_id' => $rx->patient_id, 'prescription_id' => $rx->id, 'visit_id' => $rx->visit_id, 'idempotency_key' => $idempotencyKey,
                'dispensed_on' => today()->toDateString(), 'dispensed_by' => Auth::id(), 'notes' => $notes ? mb_substr($notes, 0, 1000) : null,
            ]);
            $dispensing->forceFill(['organization_id' => $org, 'branch_id' => $branch->id])->save();

            $summary = [];
            foreach ($plan as $itemId => [$state, $req, $milli]) {
                $medicine = $state['medicine'];
                $movements = $this->stock->applyOut($state['stockItem'], $branch, InventoryMovementType::Dispense, $milli, [
                    'batch_id' => $req['batch_id'], 'forbid_negative' => true,
                    'reason' => 'Dispensed to patient #'.$rx->patient_id.' on prescription #'.$rx->id.' (dispensing #'.$dispensing->id.')',
                ]);

                $line = DispensingLine::create([
                    'dispensing_id' => $dispensing->id, 'prescription_item_id' => $itemId, 'medicine_id' => $medicine->id, 'inventory_item_id' => $state['stockItem']->id,
                    'drug' => $state['item']->drug, 'quantity' => $req['quantity'], 'unit' => $medicine->unit, 'stock_quantity' => InventoryQty::column($milli),
                    'unit_price' => $medicine->selling_price, 'gst_percent' => $medicine->gst_percent, 'hsn_code' => $medicine->hsn_code,
                ]);
                foreach ($movements as $m) {
                    $batch = $m->batch_id ? InventoryBatch::withoutGlobalScopes()->find($m->batch_id) : null;
                    DispensingBatch::create([
                        'dispensing_line_id' => $line->id, 'batch_id' => $batch?->id, 'batch_no' => $batch?->batch_no, 'expiry_date' => $batch?->expiry_date?->toDateString(),
                        'stock_quantity' => InventoryQty::column(abs(InventoryQty::milli($m->quantity))), 'movement_id' => $m->id,
                    ]);
                }
                $summary[] = ['drug' => $state['item']->drug, 'quantity' => $req['quantity']];
            }

            $this->audit($rx, 'dispensed', ['dispensing' => $dispensing->id, 'branch_id' => $branch->id, 'lines' => $summary]);

            return $dispensing->load('lines.batches');
        });
    }

    // ───────── billing ─────────

    /**
     * Bill a dispensing: one pharmacy invoice for its lines, separate from the consultation bill. Allowed once per dispensing (a second attempt
     * is refused, and the database refuses to bill a dispensed line twice).
     *
     * @param  array{pay_amount?: mixed, pay_mode?: ?string, pay_reference?: ?string}  $payment
     */
    public function bill(Dispensing $dispensing, array $payment = []): Invoice
    {
        return DB::transaction(function () use ($dispensing, $payment) {
            $d = Dispensing::withoutGlobalScope('branch')->whereKey($dispensing->id)->lockForUpdate()->firstOrFail();
            if ($d->invoice_id !== null) {
                throw ValidationException::withMessages(['billing' => __('This dispensing has already been billed.')]);
            }
            $lines = $d->lines()->get();
            if ($lines->isEmpty() || DB::table('invoice_items')->whereIn('dispensing_line_id', $lines->pluck('id'))->exists()) {
                throw ValidationException::withMessages(['billing' => __('These medicines have already been billed.')]);
            }
            $rx = PatientPrescription::withoutGlobalScope('branch')->withTrashed()->find($d->prescription_id);

            $items = $lines->map(fn (DispensingLine $l) => [
                'service_id' => null, 'dispensing_line_id' => $l->id, 'description' => $l->drug.' (dispensed)',
                'quantity' => $l->quantity, 'unit_price' => $l->unit_price, 'discount_amount' => 0, 'gst_percent' => $l->gst_percent, 'hsn_sac' => $l->hsn_code,
            ])->all();

            $invoice = $this->invoices->create([
                'patient_id' => $d->patient_id, 'visit_id' => $d->visit_id, 'doctor_id' => $rx?->doctor_id, 'invoice_date' => today()->toDateString(),
                'items' => $items, 'source' => 'pharmacy', 'notes' => __('Medicines dispensed on prescription of :v1.', ['v1' => format_date($rx?->prescribed_on)]),
                'pay_amount' => $payment['pay_amount'] ?? 0, 'pay_mode' => $payment['pay_mode'] ?? null, 'pay_reference' => $payment['pay_reference'] ?? null,
            ]);
            $d->forceFill(['invoice_id' => $invoice->id])->save();
            if ($rx !== null) {
                $this->audit($rx, 'dispensing billed', ['dispensing' => $d->id, 'invoice' => $invoice->invoice_number, 'total' => $invoice->grand_total]);
            }

            return $invoice;
        });
    }

    // ───────── internals ─────────

    /** @return int|null thousandths of a stock unit for this many prescribing units, or null when it is not exact */
    private function stockMilli(int $units, float $packSize): ?int
    {
        $packSize = $packSize > 0 ? $packSize : 1.0;
        $milli = $units * 1000 / $packSize;

        return abs($milli - round($milli)) < 1e-9 && round($milli) >= 1 ? (int) round($milli) : null;
    }

    private function unitLabel(?Medicine $m): string
    {
        return $m?->unit ? (string) (config('prescribing.units.'.$m->unit) ?? $m->unit) : __('units');
    }

    private function audit(PatientPrescription $rx, string $event, array $new): void
    {
        $alias = $rx->getMorphClass();
        $label = $rx->auditLabel();
        ActivityLog::create([
            'user_id' => Auth::id(), 'event' => $event, 'subject_type' => $alias, 'subject_id' => $rx->getKey(), 'subject_label' => mb_substr($label, 0, 150),
            'description' => (ActivityLog::types()[$alias] ?? $alias)." {$label} {$event}", 'old_values' => null, 'new_values' => $new,
            'ip_address' => app()->runningInConsole() ? null : request()->ip(),
            'impersonated_by' => request()->hasSession() ? request()->session()->get('impersonator_id') : null,
            'created_at' => now(), 'branch_id' => $rx->branch_id, 'organization_id' => $rx->organization_id,
        ]);
    }
}
