<?php

namespace App\Services;

use App\Models\DentalPlanItem;
use App\Models\Invoice;
use App\Models\Patient;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Turns approved procedures into a bill. It never touches totals itself: the invoice is created by the existing
 * InvoiceService (so InvoiceCalculator, numbering, status and audit rules all apply), and saved invoices stay immutable.
 * "Add to an existing invoice" is therefore done the way the rest of the app does it: raise a new bill; payments
 * are then taken through the normal payment screens.
 */
class DentalBillingService
{
    public function __construct(private readonly InvoiceService $invoices) {}

    /**
     * @param  list<int>  $itemIds  procedures of this patient to bill together
     *
     * @throws ValidationException when a procedure is not approved, has no price, or is already on a live bill
     */
    public function bill(Patient $patient, array $itemIds, ?string $invoiceDate = null, ?string $notes = null): Invoice
    {
        $itemIds = array_values(array_unique(array_map('intval', $itemIds)));
        if ($itemIds === []) {
            throw ValidationException::withMessages(['items' => __('Choose at least one procedure to bill.')]);
        }

        return DB::transaction(function () use ($patient, $itemIds, $invoiceDate, $notes) {
            // Lock the procedures first: two desks billing the same procedure at once must end with one bill.
            $items = DentalPlanItem::query()->whereIn('id', $itemIds)->where('patient_id', $patient->id)
                ->with(['service', 'invoice', 'plan'])->orderBy('id')->lockForUpdate()->get();

            if ($items->count() !== count($itemIds)) {
                throw ValidationException::withMessages(['items' => __('One of the selected procedures was not found for this patient.')]);
            }

            foreach ($items as $item) {
                if (! $item->status->isBillable()) {
                    throw ValidationException::withMessages(['items' => "\"{$item->description}\" is {$item->status->label()}. Only approved (planned, in progress or completed) procedures can be billed."]);
                }
                if ($item->isBilled()) {
                    throw ValidationException::withMessages(['items' => "\"{$item->description}\" is already on bill {$item->invoice->invoice_number}."]);
                }
                if ($item->service === null || to_paise($item->estimated_price) <= 0) {
                    throw ValidationException::withMessages(['items' => "\"{$item->description}\" needs a service and a price above zero before it can be billed."]);
                }
            }

            $doctorIds = $items->pluck('doctor_id')->filter()->unique();
            $lines = $items->map(fn (DentalPlanItem $item) => [
                'service_id' => $item->service_id,
                'quantity' => 1,
                'unit_price' => $item->estimated_price,
                'discount_amount' => $item->discount_amount,
                'gst_percent' => $item->service->gst_percent ?? 0,
            ])->all();

            $invoice = $this->invoices->create([
                'patient_id' => $patient->id,
                'doctor_id' => $doctorIds->count() === 1 ? $doctorIds->first() : null,
                'invoice_date' => $invoiceDate ?: today()->toDateString(),
                'items' => $lines,
                'notes' => $notes ?: 'Dental treatment: '.$items->pluck('plan.title')->unique()->implode(', '),
            ]);

            // InvoiceService writes the lines in the order given, so line N belongs to procedure N.
            $invoiceItems = $invoice->items()->orderBy('id')->get()->values();
            foreach ($items->values() as $i => $item) {
                $item->forceFill(['invoice_id' => $invoice->id, 'invoice_item_id' => $invoiceItems[$i]->id])->save();
            }

            return $invoice;
        });
    }
}
