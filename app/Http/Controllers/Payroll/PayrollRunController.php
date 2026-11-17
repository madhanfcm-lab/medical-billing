<?php

namespace App\Http\Controllers\Payroll;

use App\Enums\PayrollStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Payroll\GenerateRunRequest;
use App\Http\Requests\Payroll\ReverseRequest;
use App\Models\PayrollRun;
use App\Services\PayrollService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use Yajra\DataTables\Facades\DataTables;

class PayrollRunController extends Controller
{
    public function index(Request $request): View|JsonResponse
    {
        if ($request->ajax()) {
            $query = PayrollRun::query()->with('branch:id,name')
                ->when($request->filled('status') && PayrollStatus::tryFrom((string) $request->input('status')), fn ($q) => $q->where('status', $request->input('status')))
                ->when($request->filled('month') && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) $request->input('month')), fn ($q) => $q->whereDate('period_month', $request->input('month').'-01'));

            return DataTables::eloquent($query)
                ->editColumn('period_month', fn (PayrollRun $r) => '<a href="'.route('payroll.runs.show', $r).'" class="fw-semibold">'.e($r->month_label).'</a><div class="small text-muted">Run #'.$r->id.'</div>')
                ->addColumn('branch', fn (PayrollRun $r) => e($r->branch?->name ?? '—'))
                ->editColumn('employee_count', fn (PayrollRun $r) => (int) $r->employee_count)
                ->editColumn('total_gross', fn (PayrollRun $r) => money($r->total_gross))
                ->editColumn('total_deductions', fn (PayrollRun $r) => money($r->total_deductions))
                ->editColumn('total_net', fn (PayrollRun $r) => '<strong>'.money($r->total_net).'</strong>')
                ->editColumn('status', fn (PayrollRun $r) => view('payroll.partials.status', ['status' => $r->status])->render())
                ->addColumn('actions', fn (PayrollRun $r) => '<a href="'.route('payroll.runs.show', $r).'" class="btn btn-sm btn-outline-primary" title="Open"><i class="bi bi-eye"></i></a>')
                ->rawColumns(['period_month', 'total_net', 'status', 'actions'])
                ->toJson();
        }

        return view('payroll.index', ['statuses' => PayrollStatus::cases()]);
    }

    public function create(): View
    {
        return view('payroll.runs.create', ['month' => today()->startOfMonth()]);
    }

    public function store(GenerateRunRequest $request, PayrollService $payroll): RedirectResponse
    {
        $result = $payroll->generate(Carbon::parse($request->validated('month')));

        $redirect = redirect()->route('payroll.runs.show', $result['run'])
            ->with('success', 'Payroll for '.$result['run']->month_label.' generated as a draft for '.$result['run']->employee_count.' employee(s). Nothing is paid yet.');
        if ($result['no_structure']->isNotEmpty()) {
            $redirect->with('info', 'Skipped (no salary structure): '.$result['no_structure']->pluck('name')->implode(', ').'.');
        }

        return $redirect;
    }

    public function show(PayrollRun $run): View
    {
        $run->load(['branch:id,name', 'reviewer:id,name', 'approver:id,name']);

        return view('payroll.runs.show', [
            'run' => $run,
            'entries' => $run->entries()->with(['employee', 'salaryPayment'])->orderByRaw("case when status = 'reversed' then 1 else 0 end")->orderBy('id')->get(),
        ]);
    }

    public function review(PayrollRun $run, PayrollService $payroll, Request $request): RedirectResponse
    {
        $payroll->review($run, $request->user());

        return back()->with('success', __('Payroll marked as reviewed. It can still be reopened until it is approved.'));
    }

    public function reopen(PayrollRun $run, PayrollService $payroll): RedirectResponse
    {
        $payroll->reopen($run);

        return back()->with('success', __('Payroll reopened as a draft.'));
    }

    public function approve(PayrollRun $run, PayrollService $payroll, Request $request): RedirectResponse
    {
        $payroll->approve($run, $request->user());

        return back()->with('success', __('Payroll approved and frozen. Pay each salary when it is actually paid.'));
    }

    public function reverse(ReverseRequest $request, PayrollRun $run, PayrollService $payroll): RedirectResponse
    {
        // discarding a draft or reviewed payroll is a manager's job; reversing approved payroll needs the approval right
        abort_unless($request->user()->can($run->status === PayrollStatus::Approved ? 'payroll.approve' : 'payroll.manage'), 403);
        $payroll->reverseRun($run, $request->user(), $request->validated('reason'));

        return redirect()->route('payroll.runs.show', $run)->with('success', __('Payroll reversed. The entries are kept for history and the month can be generated again.'));
    }
}
