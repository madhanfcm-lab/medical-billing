<?php

namespace App\Models\Builders;

use App\Models\PatientPrescription;
use Illuminate\Database\Eloquent\Builder;
use LogicException;

/**
 * The query builder of PatientPrescriptionItem: bulk updates, deletes and inserts (which never fire model events) are refused whenever a line
 * of a final or superseded prescription would be touched. A save() on a single line is already guarded by the model's events.
 */
class PrescriptionItemBuilder extends Builder
{
    public function update(array $values)
    {
        $this->assertParentsAreDrafts();

        return parent::update($values);
    }

    public function increment($column, $amount = 1, array $extra = [])
    {
        $this->assertParentsAreDrafts();

        return parent::increment($column, $amount, $extra);
    }

    public function decrement($column, $amount = 1, array $extra = [])
    {
        $this->assertParentsAreDrafts();

        return parent::decrement($column, $amount, $extra);
    }

    public function truncate()
    {
        throw new LogicException('Prescription lines are never truncated.');
    }

    public function delete()
    {
        $this->assertParentsAreDrafts();

        return parent::delete();
    }

    /** @param  array<int|string, mixed>  $values */
    public function insert(array $values)
    {
        $this->assertRowsBelongToDrafts($values);

        return parent::insert($values);
    }

    /** @param  array<int|string, mixed>  $values */
    public function insertOrIgnore(array $values)
    {
        $this->assertRowsBelongToDrafts($values);

        return parent::insertOrIgnore($values);
    }

    /** @param  array<int|string, mixed>  $values */
    public function upsert(array $values, $uniqueBy, $update = null)
    {
        $this->assertRowsBelongToDrafts($values);

        return parent::upsert($values, $uniqueBy, $update);
    }

    private function assertParentsAreDrafts(): void
    {
        $parents = (clone $this)->toBase()->select($this->getModel()->qualifyColumn('patient_prescription_id'));
        if (PatientPrescription::withoutGlobalScopes()->withTrashed()->whereIn('id', $parents)->where('status', '!=', PatientPrescription::DRAFT)->exists()) {
            throw new LogicException('The lines of a final prescription cannot be changed or deleted. Start a correction instead.');
        }
    }

    /** @param  array<int|string, mixed>  $values  one row, or a list of rows */
    private function assertRowsBelongToDrafts(array $values): void
    {
        $rows = isset($values[0]) && is_array($values[0]) ? $values : [$values];
        $ids = collect($rows)->pluck('patient_prescription_id')->filter()->unique()->all();
        if ($ids !== [] && PatientPrescription::withoutGlobalScopes()->withTrashed()->whereIn('id', $ids)->where('status', '!=', PatientPrescription::DRAFT)->exists()) {
            throw new LogicException('Lines cannot be added to a final prescription. Start a correction instead.');
        }
    }
}
