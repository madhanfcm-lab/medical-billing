<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\PayrollStructure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PayrollStructureService
{
    /** The structure that applies to a salary month: the latest one effective on or before the month's last day. */
    public function applicableFor(Employee $employee, Carbon $month): ?PayrollStructure
    {
        return PayrollStructure::query()->where('employee_id', $employee->id)
            ->whereDate('effective_from', '<=', $month->copy()->endOfMonth()->toDateString())
            ->orderByDesc('effective_from')->with('lines')->first();
    }

    /**
     * Save a new version of an employee's structure. A version that payroll has already used is never edited:
     * the new pay has to start from a later date. An unused version with the same start date is replaced.
     *
     * @param  array{effective_from: string, basic_salary: string|float, notes?: ?string, lines?: list<array<string, mixed>>}  $data
     */
    public function save(Employee $employee, array $data): PayrollStructure
    {
        return DB::transaction(function () use ($employee, $data) {
            $structure = PayrollStructure::query()->where('employee_id', $employee->id)
                ->whereDate('effective_from', $data['effective_from'])->lockForUpdate()->first();

            if ($structure && $structure->entries()->exists()) {
                throw ValidationException::withMessages(['effective_from' => __('Payroll has already been generated with the structure that starts on this date, so it is kept as it is. Choose a later start date for the new pay.')]);
            }

            $before = $structure ? $this->snapshot($structure) : null;

            if ($structure) {
                $structure->update(['basic_salary' => $data['basic_salary'], 'notes' => $data['notes'] ?? null]);
                $structure->lines()->delete();
            } else {
                $structure = new PayrollStructure(['employee_id' => $employee->id, 'effective_from' => $data['effective_from'], 'basic_salary' => $data['basic_salary'], 'notes' => $data['notes'] ?? null]);
                $structure->branch_id = $employee->branch_id;
                $structure->save();
            }

            foreach (array_values($data['lines'] ?? []) as $i => $line) {
                $structure->lines()->create([
                    'name' => trim($line['name']), 'kind' => $line['kind'], 'calc_type' => $line['calc_type'],
                    'value' => $line['value'], 'prorate' => $line['calc_type'] === 'fixed' && ! empty($line['prorate']), 'sort' => ($i + 1) * 10,
                ]);
            }

            $after = $this->snapshot($structure->refresh());
            if ($before !== $after) {
                // the components are not columns of the structure row, so leave an explicit audit line for them
                app(ActivityLogger::class)->write($structure, 'components changed', $before === null ? null : ['components' => $before], ['components' => $after]);
            }

            return $structure;
        });
    }

    /** @return list<array<string, mixed>> */
    private function snapshot(PayrollStructure $structure): array
    {
        return $structure->lines()->get()->map(fn ($l) => [
            'name' => $l->name, 'kind' => $l->kind->value, 'calc_type' => $l->calc_type->value, 'value' => (string) $l->value, 'prorate' => $l->prorate,
        ])->all();
    }
}
