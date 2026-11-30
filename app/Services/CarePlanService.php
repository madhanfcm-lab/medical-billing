<?php

namespace App\Services;

use App\Enums\CarePlanItemStatus;
use App\Enums\CarePlanStatus;
use App\Models\CarePlan;
use App\Models\CarePlanItem;
use App\Models\Invoice;
use App\Models\Patient;
use App\Models\Service;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Care plans: a treatment or procedure plan with an estimate, for specialties without a dental-style chart.
 *
 *  - A line's price, GST and HSN are copied from the clinic's own service list when the line is added (a later price change never alters an estimate).
 *    A line may also be typed freely with its own price.
 *  - The plan moves through proposed → accepted → in progress → completed by itself as lines are done; it can be cancelled while nothing is billed.
 *  - Billing is a separate, explicit step: the chosen lines go on ONE invoice (marked "care_plan"), each line at most once (unique key in the database).
 *  - A billed line is locked (price and quantity) and cannot be cancelled here: refunds are not part of this module.
 */
class CarePlanService
{
    public function __construct(private readonly InvoiceService $invoices) {}

    /**
     * @param  array{title: string, specialty?: ?string, visit_id?: ?int, doctor_id?: ?int, notes?: ?string}  $data
     * @param  list<array{service_id?: ?int, description?: ?string, quantity?: int|string, unit_price?: float|string|null, notes?: ?string}>  $items
     */
    public function create(Patient $patient, array $data, array $items): CarePlan
    {
        $rows = $this->rows($items);
        if ($rows === []) {
            throw ValidationException::withMessages(['items' => __('Add at least one procedure to the plan.')]);
        }

        return DB::transaction(function () use ($patient, $data, $rows) {
            $plan = (new CarePlan)->belongToPatient($patient);
            $plan->fill(['title' => trim($data['title']), 'specialty' => $data['specialty'] ?? null, 'visit_id' => $data['visit_id'] ?? null, 'doctor_id' => $data['doctor_id'] ?? null, 'notes' => $this->blank($data['notes'] ?? null)]);
            $plan->forceFill(['status' => CarePlanStatus::Proposed])->save();
            foreach ($rows as $n => $row) {
                $plan->items()->create($row + ['position' => $n, 'status' => CarePlanItemStatus::Planned->value]);
            }

            return $plan->load('items');
        });
    }

    /**
     * Change the plan's title, notes and its UNBILLED lines. Billed lines are never touched. A line sent with its id is updated, a line without an id is
     * added, and an unbilled line that is not sent is removed.
     *
     * @param  list<array<string, mixed>>  $items
     */
    public function update(CarePlan $plan, array $data, array $items): CarePlan
    {
        return DB::transaction(function () use ($plan, $data, $items) {
            $plan = $this->lock($plan);
            if (! $plan->status->isOpen()) {
                throw ValidationException::withMessages(['plan' => __('A completed or cancelled plan cannot be changed.')]);
            }
            $existing = $plan->items()->get()->keyBy('id');
            $keep = [];
            $position = 0;
            foreach ($items as $raw) {
                $id = (int) ($raw['id'] ?? 0);
                $item = $id ? $existing->get($id) : null;
                if ($id && $item === null) {
                    throw ValidationException::withMessages(['items' => __('One of those lines is not part of this plan.')]);
                }
                if ($item !== null) {
                    $keep[] = $item->id;
                    if (! $item->isBilled() && $item->status !== CarePlanItemStatus::Cancelled) {
                        $row = $this->rows([$raw], keepServicePrice: $item)[0] ?? null;
                        if ($row !== null) {
                            $item->update($row + ['position' => $position]);
                        }
                    }
                    $position++;

                    continue;
                }
                $row = $this->rows([$raw])[0] ?? null;
                if ($row !== null) {
                    $plan->items()->create($row + ['position' => $position++, 'status' => CarePlanItemStatus::Planned->value])->id;
                }
            }
            foreach ($existing as $item) {
                if (! in_array($item->id, $keep, true) && ! $item->isBilled() && $item->status === CarePlanItemStatus::Planned) {
                    $item->delete();
                } elseif (! in_array($item->id, $keep, true) && $item->isBilled()) {
                    throw ValidationException::withMessages(['items' => __(':v1 has been billed and cannot be removed.', ['v1' => $item->description])]);
                }
            }
            if ($plan->items()->where('status', '!=', CarePlanItemStatus::Cancelled->value)->count() === 0) {
                throw ValidationException::withMessages(['items' => __('A plan needs at least one procedure.')]);
            }
            $plan->fill(['title' => trim($data['title']), 'specialty' => $data['specialty'] ?? $plan->specialty, 'visit_id' => $data['visit_id'] ?? $plan->visit_id, 'doctor_id' => $data['doctor_id'] ?? $plan->doctor_id, 'notes' => $this->blank($data['notes'] ?? null)])->save();
            $this->refreshStatus($plan);

            return $plan->load('items');
        });
    }

    /** The patient agreed to the plan. */
    public function accept(CarePlan $plan): CarePlan
    {
        return DB::transaction(function () use ($plan) {
            $plan = $this->lock($plan);
            if ($plan->status !== CarePlanStatus::Proposed) {
                throw ValidationException::withMessages(['plan' => __('Only a proposed plan can be accepted.')]);
            }
            $plan->forceFill(['status' => CarePlanStatus::Accepted, 'accepted_on' => today()])->save();

            return $plan;
        });
    }

    /** A procedure was carried out. */
    public function markDone(CarePlan $plan, CarePlanItem $item, ?string $date = null): CarePlanItem
    {
        return DB::transaction(function () use ($plan, $item, $date) {
            $plan = $this->lock($plan);
            $item = $this->item($plan, $item);
            if (! $plan->status->isOpen()) {
                throw ValidationException::withMessages(['plan' => __('This plan is closed.')]);
            }
            if ($item->status !== CarePlanItemStatus::Planned) {
                throw ValidationException::withMessages(['item' => __('Only a planned procedure can be marked done.')]);
            }
            $item->update(['status' => CarePlanItemStatus::Done, 'done_on' => $date ?: today()->toDateString()]);
            $this->refreshStatus($plan);

            return $item;
        });
    }

    /** A procedure will not be done. Not allowed once billed (refunds are not part of this module). */
    public function cancelItem(CarePlan $plan, CarePlanItem $item): CarePlanItem
    {
        return DB::transaction(function () use ($plan, $item) {
            $plan = $this->lock($plan);
            $item = $this->item($plan, $item);
            if ($item->isBilled()) {
                throw ValidationException::withMessages(['item' => __(':v1 has already been billed, so it cannot be cancelled here.', ['v1' => $item->description])]);
            }
            if ($item->status !== CarePlanItemStatus::Planned) {
                throw ValidationException::withMessages(['item' => __('Only a planned procedure can be cancelled.')]);
            }
            $item->update(['status' => CarePlanItemStatus::Cancelled]);
            $this->refreshStatus($plan);

            return $item;
        });
    }

    /** Cancel the whole plan. Refused once anything has been billed. */
    public function cancel(CarePlan $plan, string $reason): CarePlan
    {
        return DB::transaction(function () use ($plan, $reason) {
            $plan = $this->lock($plan);
            if (! $plan->status->isOpen()) {
                throw ValidationException::withMessages(['plan' => __('This plan is already closed.')]);
            }
            if ($plan->items()->get()->contains(fn (CarePlanItem $i) => $i->isBilled())) {
                throw ValidationException::withMessages(['plan' => __('Part of this plan has been billed, so it cannot be cancelled as a whole. Cancel the lines that have not been billed instead.')]);
            }
            $plan->items()->where('status', CarePlanItemStatus::Planned->value)->update(['status' => CarePlanItemStatus::Cancelled->value]);
            $plan->forceFill(['status' => CarePlanStatus::Cancelled, 'cancel_reason' => mb_substr(trim($reason), 0, 255)])->save();

            return $plan;
        });
    }

    /**
     * Bill the chosen lines on one invoice (marked "care_plan"), separate from the consultation bill. A line must not be cancelled or billed already.
     *
     * @param  list<int>  $itemIds
     * @param  array{pay_amount?: mixed, pay_mode?: ?string, pay_reference?: ?string}  $payment
     */
    public function bill(CarePlan $plan, array $itemIds, array $payment = []): Invoice
    {
        if ($itemIds === []) {
            throw ValidationException::withMessages(['items' => __('Choose at least one line to bill.')]);
        }

        return DB::transaction(function () use ($plan, $itemIds, $payment) {
            $plan = $this->lock($plan);
            if ($plan->status === CarePlanStatus::Cancelled) {
                throw ValidationException::withMessages(['items' => __('This plan is cancelled and cannot be billed.')]);
            }
            $items = $plan->items()->whereIn('id', $itemIds)->lockForUpdate()->get();
            if ($items->count() !== count(array_unique($itemIds))) {
                throw ValidationException::withMessages(['items' => __('One of those lines is not part of this plan.')]);
            }
            foreach ($items as $item) {
                if ($item->status === CarePlanItemStatus::Cancelled) {
                    throw ValidationException::withMessages(['items' => __(':v1 is cancelled and cannot be billed.', ['v1' => $item->description])]);
                }
                if ($item->isBilled()) {
                    throw ValidationException::withMessages(['items' => __(':v1 has already been billed.', ['v1' => $item->description])]);
                }
            }

            $invoice = $this->invoices->create([
                'patient_id' => $plan->patient_id, 'visit_id' => $plan->visit_id, 'doctor_id' => $plan->doctor_id, 'invoice_date' => today()->toDateString(), 'source' => 'care_plan',
                'notes' => __('Care plan: :v1.', ['v1' => $plan->title]),
                'items' => $items->map(fn (CarePlanItem $i) => [
                    'service_id' => $i->service_id, 'care_plan_item_id' => $i->id, 'description' => $i->description, 'quantity' => $i->quantity, 'unit_price' => $i->unit_price,
                    'discount_amount' => 0, 'gst_percent' => $i->gst_percent, 'hsn_sac' => $i->hsn_code,
                ])->all(),
                'pay_amount' => $payment['pay_amount'] ?? 0, 'pay_mode' => $payment['pay_mode'] ?? null, 'pay_reference' => $payment['pay_reference'] ?? null,
            ]);
            app(ActivityLogger::class)->write($plan, 'billed', null, ['invoice' => $invoice->invoice_number, 'total' => $invoice->grand_total, 'lines' => $items->pluck('description')->all()]);

            return $invoice;
        });
    }

    /** What the patient would pay for the plan's open lines, and what is already billed. @return array{estimate: float, billed: float, remaining: float} */
    public function totals(CarePlan $plan): array
    {
        $items = $plan->items->where('status', '!=', CarePlanItemStatus::Cancelled);
        $estimate = round((float) $items->sum(fn (CarePlanItem $i) => $i->total()), 2);
        $billed = round((float) $items->filter(fn (CarePlanItem $i) => $i->invoiceItem !== null)->sum(fn (CarePlanItem $i) => $i->total()), 2);

        return ['estimate' => $estimate, 'billed' => $billed, 'remaining' => round($estimate - $billed, 2)];
    }

    /** proposed/accepted → in progress as soon as one line is done → completed when every line that is not cancelled is done. */
    private function refreshStatus(CarePlan $plan): void
    {
        if (! $plan->status->isOpen()) {
            return;
        }
        $live = $plan->items()->where('status', '!=', CarePlanItemStatus::Cancelled->value)->get();
        $done = $live->where('status', CarePlanItemStatus::Done)->count();
        $new = match (true) {
            $live->isEmpty() => CarePlanStatus::Cancelled,
            $done === $live->count() => CarePlanStatus::Completed,
            $done > 0 => CarePlanStatus::InProgress,
            default => $plan->accepted_on !== null ? CarePlanStatus::Accepted : CarePlanStatus::Proposed,
        };
        if ($new !== $plan->status) {
            $plan->forceFill(['status' => $new])->save();
        }
    }

    /**
     * Clean rows: a line picked from the service list takes the clinic's price, GST and HSN; a typed line needs a name and a price. When updating an existing
     * line that came from the service list, its own copied price is kept unless the form sent a different one.
     *
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    private function rows(array $items, ?CarePlanItem $keepServicePrice = null): array
    {
        $rows = [];
        foreach ($items as $raw) {
            $serviceId = filled($raw['service_id'] ?? null) ? (int) $raw['service_id'] : null;
            $service = $serviceId ? Service::query()->where('is_active', true)->find($serviceId) : null;
            if ($serviceId && $service === null && ($keepServicePrice === null || (int) $keepServicePrice->service_id !== $serviceId)) {
                throw ValidationException::withMessages(['items' => __('That procedure is not in your service list (or is switched off).')]);
            }
            $description = trim((string) preg_replace('/\s+/u', ' ', (string) ($raw['description'] ?? '')));
            $description = $description !== '' ? $description : ($service?->name ?? '');
            if ($description === '') {
                continue;   // a blank row is simply ignored
            }
            $price = $raw['unit_price'] ?? null;
            if (($price === null || $price === '') && $service !== null) {
                $price = $service->default_price;
            }
            if ($price === null || $price === '' || ! is_numeric($price) || (float) $price < 0 || (float) $price > 9999999) {
                throw ValidationException::withMessages(['items' => __('Enter a price for :v1.', ['v1' => $description])]);
            }
            $qty = (int) ($raw['quantity'] ?? 1);
            if ($qty < 1 || $qty > 999) {
                throw ValidationException::withMessages(['items' => __('The quantity for :v1 must be between 1 and 999.', ['v1' => $description])]);
            }
            $rows[] = [
                'service_id' => $service?->id ?? ($keepServicePrice?->service_id), 'description' => mb_substr($description, 0, 200), 'quantity' => $qty, 'unit_price' => round((float) $price, 2),
                'gst_percent' => $service?->gst_percent ?? ($keepServicePrice?->gst_percent ?? 0), 'hsn_code' => $service?->hsn_sac ?? $keepServicePrice?->hsn_code, 'notes' => $this->blank($raw['notes'] ?? null),
            ];
        }

        return $rows;
    }

    private function item(CarePlan $plan, CarePlanItem $item): CarePlanItem
    {
        return $plan->items()->whereKey($item->getKey())->lockForUpdate()->firstOrFail();
    }

    private function lock(CarePlan $plan): CarePlan
    {
        return CarePlan::query()->whereKey($plan->getKey())->lockForUpdate()->firstOrFail();
    }

    private function blank(mixed $v): ?string
    {
        $v = trim((string) $v);

        return $v === '' ? null : mb_substr($v, 0, 2000);
    }
}
