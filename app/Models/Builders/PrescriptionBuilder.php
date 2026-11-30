<?php

namespace App\Models\Builders;

use App\Models\PatientPrescription;
use Illuminate\Database\Eloquent\Builder;
use LogicException;

/**
 * The query builder of PatientPrescription. The model's own events already refuse to change or delete a final prescription, but a bulk query
 * (Model::query()->where(...)->update()/delete()) never fires model events. This closes that gap: a bulk update or delete is refused when it
 * could touch any prescription that is not a draft, and a bulk update may never write the lifecycle columns (status, finalized_*, version,
 * supersedes_id, superseded_at): those change only through PrescriptionService, one prescription at a time, via the model.
 *
 * The check runs BEFORE anything is written, so a refused call changes nothing (not even the drafts that were in the same query).
 * Raw DB::table() writes are outside Eloquent and are not covered (and the database has no triggers by design).
 */
class PrescriptionBuilder extends Builder
{
    private const LIFECYCLE = ['status', 'finalized_at', 'finalized_by', 'version', 'supersedes_id', 'superseded_at'];

    public function update(array $values)
    {
        // A save() on the model has already passed the model's checks (it says so just before it queries); everything else is a bulk call.
        if (! PatientPrescription::consumeModelWrite()) {
            $this->assertOnlyDrafts();
            if (array_intersect(array_keys($values), self::LIFECYCLE) !== []) {
                throw new LogicException('A prescription\'s status and version change only through the prescription service, one prescription at a time.');
            }
        }

        return parent::update($values);
    }

    // Counters and touch() write too (and skip update()), so they follow the same rule.
    public function increment($column, $amount = 1, array $extra = [])
    {
        return $this->guardedCounter($column, $extra, fn () => parent::increment($column, $amount, $extra));
    }

    public function decrement($column, $amount = 1, array $extra = [])
    {
        return $this->guardedCounter($column, $extra, fn () => parent::decrement($column, $amount, $extra));
    }

    public function touch($column = null)
    {
        $this->assertOnlyDrafts();

        return parent::touch($column);
    }

    /** An "insert or update" could rewrite an existing prescription: not available on this table. */
    public function upsert(array $values, $uniqueBy, $update = null)
    {
        throw new LogicException('Prescriptions are not written with upsert(). Use the prescription service.');
    }

    public function truncate()
    {
        throw new LogicException('Prescriptions are never truncated.');
    }

    public function delete()
    {
        $this->assertOnlyDrafts();

        return parent::delete();
    }

    /** Soft-delete macros normally provide this; defined here so it cannot skip the check. */
    public function forceDelete()
    {
        $this->assertOnlyDrafts();

        return $this->toBase()->delete();
    }

    private function guardedCounter(mixed $column, array $extra, callable $run): mixed
    {
        $this->assertOnlyDrafts();
        if (array_intersect(array_merge([is_string($column) ? $column : ''], array_keys($extra)), self::LIFECYCLE) !== []) {
            throw new LogicException('A prescription\'s status and version change only through the prescription service, one prescription at a time.');
        }

        return $run();
    }

    private function assertOnlyDrafts(): void
    {
        if ((clone $this)->where($this->getModel()->qualifyColumn('status'), '!=', PatientPrescription::DRAFT)->exists()) {
            throw new LogicException('A final prescription cannot be changed or deleted. Start a correction instead.');
        }
    }
}
