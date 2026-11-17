<?php

namespace App\Services;

use App\Enums\DentalStatus;
use App\Models\DentalPlan;
use App\Models\DentalPlanItem;
use App\Models\Patient;
use App\Models\Service;
use App\Support\DentalNotation;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Treatment plans and their procedures. The plan's status is never typed in: it is derived from its procedures
 * (all done = completed, some started or done = in progress, ...), so it cannot disagree with them.
 * Money is held in decimal(12,2) and compared in paise; billing is DentalBillingService's job.
 */
class DentalPlanService
{
    /**
     * @param  array<string, mixed>  $data  title, diagnosis, notes, doctor_id, start_date, target_date, items[]
     */
    public function create(Patient $patient, array $data): DentalPlan
    {
        return DB::transaction(function () use ($patient, $data) {
            $plan = new DentalPlan([
                'patient_id' => $patient->id, 'doctor_id' => $data['doctor_id'] ?? null, 'title' => $data['title'],
                'diagnosis' => $data['diagnosis'] ?? null, 'notes' => $data['notes'] ?? null,
                'start_date' => $data['start_date'] ?? null, 'target_date' => $data['target_date'] ?? null,
            ]);
            $plan->status = DentalStatus::Pending;
            $this->stamp($plan, $patient);
            $plan->save();

            foreach (array_values($data['items'] ?? []) as $i => $item) {
                $this->makeItem($plan, $patient, $item, $i);
            }

            return $this->sync($plan);
        });
    }

    /** @param  array<string, mixed>  $data */
    public function update(DentalPlan $plan, array $data): DentalPlan
    {
        $plan->fill(array_intersect_key($data, array_flip(['doctor_id', 'title', 'diagnosis', 'notes', 'start_date', 'target_date'])))->save();

        return $plan;
    }

    /** @param  array<string, mixed>  $data */
    public function addItem(DentalPlan $plan, array $data): DentalPlanItem
    {
        return DB::transaction(function () use ($plan, $data) {
            $plan = DentalPlan::query()->whereKey($plan->id)->lockForUpdate()->firstOrFail();
            $item = $this->makeItem($plan, $plan->patient()->firstOrFail(), $data, (int) $plan->items()->max('sort_order') + 1);
            $this->sync($plan);

            return $item;
        });
    }

    /**
     * Edit a procedure. Once it is on a live invoice its service and money are frozen (the invoice is immutable);
     * cancel the invoice first to change them.
     *
     * @param  array<string, mixed>  $data
     */
    public function updateItem(DentalPlanItem $item, array $data): DentalPlanItem
    {
        return DB::transaction(function () use ($item, $data) {
            $locked = DentalPlanItem::query()->whereKey($item->id)->lockForUpdate()->with('invoice')->firstOrFail();

            if ($locked->isBilled()) {
                $changesMoney = array_key_exists('estimated_price', $data) && to_paise($data['estimated_price']) !== to_paise($locked->estimated_price)
                    || array_key_exists('discount_amount', $data) && to_paise($data['discount_amount']) !== to_paise($locked->discount_amount)
                    || array_key_exists('service_id', $data) && (int) $data['service_id'] !== (int) $locked->service_id;
                if ($changesMoney) {
                    throw ValidationException::withMessages(['estimated_price' => 'This procedure is already on bill '.$locked->invoice->invoice_number.'. Its service and price can no longer be changed.']);
                }
            }

            $this->assertDiscount($data['estimated_price'] ?? $locked->estimated_price, $data['discount_amount'] ?? $locked->discount_amount);
            $locked->fill(array_intersect_key($data, array_flip($locked->getFillable())));
            if (array_key_exists('teeth', $data)) {
                $locked->teeth = DentalNotation::normalize($data['teeth']) ?: null;
            }
            $locked->save();

            return $locked;
        });
    }

    /**
     * Move a procedure along (or back). Completing records the date and, optionally, the visit it was done in.
     * A procedure on a live invoice cannot go back to pending or be cancelled: the bill would be left dangling.
     */
    public function changeStatus(DentalPlanItem $item, DentalStatus $to, ?string $completedOn = null, ?int $visitId = null): DentalPlanItem
    {
        return DB::transaction(function () use ($item, $to, $completedOn, $visitId) {
            $locked = DentalPlanItem::query()->whereKey($item->id)->lockForUpdate()->with('invoice')->firstOrFail();

            if ($locked->status === $to) {
                return $locked;
            }
            if ($locked->isBilled() && in_array($to, [DentalStatus::Pending, DentalStatus::Cancelled], true)) {
                throw ValidationException::withMessages(['status' => 'This procedure is on bill '.$locked->invoice->invoice_number.'. Cancel that bill first if it was raised by mistake.']);
            }

            $locked->status = $to;
            if ($to === DentalStatus::Completed) {
                $locked->completed_on = $completedOn ?: today()->toDateString();
                $locked->visit_id = $visitId ?? $locked->visit_id;
            } else {
                $locked->completed_on = null;
            }
            $locked->save();
            $this->sync($locked->plan()->firstOrFail());

            return $locked;
        });
    }

    /** Cancel every procedure that is still open and not billed (e.g. the patient declined the rest). Returns how many. */
    public function cancelRemaining(DentalPlan $plan): int
    {
        return DB::transaction(function () use ($plan) {
            $count = 0;
            foreach ($plan->items()->with('invoice')->lockForUpdate()->get() as $item) {
                if ($item->status->isOpen() && ! $item->isBilled()) {
                    $item->status = DentalStatus::Cancelled;
                    $item->save();
                    $count++;
                }
            }
            $this->sync($plan);

            return $count;
        });
    }

    /** Re-derive the plan's status from its procedures. */
    public function sync(DentalPlan $plan): DentalPlan
    {
        $statuses = $plan->items()->pluck('status')->map(fn ($s) => $s instanceof DentalStatus ? $s : DentalStatus::from($s));
        $live = $statuses->reject(fn ($s) => $s === DentalStatus::Cancelled);

        $status = match (true) {
            $statuses->isEmpty() => DentalStatus::Pending,
            $live->isEmpty() => DentalStatus::Cancelled,
            $live->every(fn ($s) => $s === DentalStatus::Completed) => DentalStatus::Completed,
            $live->contains(DentalStatus::InProgress) || $live->contains(DentalStatus::Completed) => DentalStatus::InProgress,
            $live->contains(DentalStatus::Planned) => DentalStatus::Planned,
            default => DentalStatus::Pending,
        };

        if ($plan->status !== $status) {
            $plan->status = $status;
            $plan->save();
        }

        return $plan;
    }

    /** @param  array<string, mixed>  $data */
    private function makeItem(DentalPlan $plan, Patient $patient, array $data, int $order): DentalPlanItem
    {
        $service = Service::query()->find($data['service_id'] ?? 0);
        $price = $data['estimated_price'] ?? $service?->default_price ?? 0;
        $discount = $data['discount_amount'] ?? 0;
        $this->assertDiscount($price, $discount);

        $item = new DentalPlanItem([
            'service_id' => $service?->id, 'doctor_id' => $data['doctor_id'] ?? $plan->doctor_id,
            'description' => filled($data['description'] ?? null) ? $data['description'] : ($service?->name ?? 'Procedure'),
            'teeth' => DentalNotation::normalize($data['teeth'] ?? []) ?: null,
            'priority' => $data['priority'] ?? 'normal', 'estimated_price' => $price, 'discount_amount' => $discount,
            'planned_date' => $data['planned_date'] ?? null,
        ]);
        $item->dental_plan_id = $plan->id;
        $item->patient_id = $patient->id;
        // A procedure starts as pending (proposed) or planned (the patient already agreed).
        $item->status = ($data['status'] ?? null) === DentalStatus::Planned->value ? DentalStatus::Planned : DentalStatus::Pending;
        $item->sort_order = $order;
        $this->stamp($item, $patient);
        $item->save();

        return $item;
    }

    private function assertDiscount(mixed $price, mixed $discount): void
    {
        if (to_paise($discount) > to_paise($price)) {
            throw ValidationException::withMessages(['discount_amount' => __('The discount cannot be more than the price.')]);
        }
    }

    /** Records belong to the patient's own organization and branch, whichever branch view the user is in. */
    private function stamp(object $model, Patient $patient): void
    {
        $model->organization_id = $patient->organization_id;
        $model->branch_id = $patient->branch_id;
    }
}
