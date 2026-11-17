<?php

namespace App\Http\Controllers\Payroll;

use App\Enums\PayrollCalcType;
use App\Enums\PayrollComponentKind;
use App\Http\Controllers\Controller;
use App\Http\Requests\Payroll\SaveStructureRequest;
use App\Models\Employee;
use App\Models\PayrollStructure;
use App\Services\PayrollStructureService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Yajra\DataTables\Facades\DataTables;

class PayrollStructureController extends Controller
{
    public function index(Request $request): View|JsonResponse
    {
        if ($request->ajax()) {
            $query = Employee::query()->active()->with('payrollStructures')
                ->when($request->input('state') === 'missing', fn ($q) => $q->whereDoesntHave('payrollStructures'));

            $current = fn (Employee $e) => $e->payrollStructures->filter(fn ($s) => $s->effective_from->lte(today()))->sortByDesc('effective_from')->first();

            return DataTables::eloquent($query)
                ->editColumn('employee_code', fn (Employee $e) => '<a href="'.route('payroll.structures.edit', $e).'" class="fw-semibold">'.e($e->employee_code).'</a>')
                ->editColumn('name', fn (Employee $e) => e($e->name).'<div class="small text-muted">'.e($e->designation ?? '').'</div>')
                ->addColumn('basic', fn (Employee $e) => ($s = $current($e)) ? money($s->basic_salary) : '<span class="badge bg-warning text-dark">Not set</span>')
                ->addColumn('effective', fn (Employee $e) => ($s = $current($e)) ? format_date($s->effective_from) : '—')
                ->addColumn('actions', fn (Employee $e) => auth()->user()->can('payroll.manage')
                    ? '<a href="'.route('payroll.structures.edit', $e).'" class="btn btn-sm btn-outline-primary" title="Salary structure"><i class="bi bi-pencil"></i></a>'
                    : '<a href="'.route('payroll.structures.edit', $e).'" class="btn btn-sm btn-outline-secondary" title="View"><i class="bi bi-eye"></i></a>')
                ->orderColumn('basic', fn ($q, $dir) => $q->orderBy('name', $dir))
                ->orderColumn('effective', fn ($q, $dir) => $q->orderBy('name', $dir))
                ->rawColumns(['employee_code', 'name', 'basic', 'actions'])
                ->toJson();
        }

        return view('payroll.structures.index');
    }

    public function edit(Employee $employee): View
    {
        $structures = PayrollStructure::query()->where('employee_id', $employee->id)->with('lines')->withCount('entries')->orderByDesc('effective_from')->get();
        $latest = $structures->first();

        return view('payroll.structures.edit', [
            'employee' => $employee,
            'structures' => $structures,
            'latest' => $latest,
            'kinds' => PayrollComponentKind::cases(),
            'calcTypes' => PayrollCalcType::cases(),
            // the form starts from the latest version's components so a raise only needs the changed numbers
            'initialLines' => old('lines', $latest?->lines->map(fn ($l) => ['name' => $l->name, 'kind' => $l->kind->value, 'calc_type' => $l->calc_type->value, 'value' => (string) $l->value, 'prorate' => $l->prorate])->all() ?? []),
        ]);
    }

    public function update(SaveStructureRequest $request, Employee $employee, PayrollStructureService $structures): RedirectResponse
    {
        $structure = $structures->save($employee, $request->validated());

        return redirect()->route('payroll.structures.edit', $employee)
            ->with('success', 'Salary structure saved: '.money($structure->basic_salary).' basic from '.format_date($structure->effective_from).'.');
    }
}
