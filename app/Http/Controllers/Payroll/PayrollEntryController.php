<?php

namespace App\Http\Controllers\Payroll;

use App\Enums\PaymentMode;
use App\Enums\PayrollComponentKind;
use App\Enums\PayrollStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Payroll\AdjustmentRequest;
use App\Http\Requests\Payroll\PayEntryRequest;
use App\Http\Requests\Payroll\ReverseRequest;
use App\Models\PayrollEntry;
use App\Models\PayrollEntryLine;
use App\Services\PayrollService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\View\View;

class PayrollEntryController extends Controller
{
    public function show(PayrollEntry $entry): View
    {
        $entry->load(['employee', 'run', 'lines', 'salaryPayment', 'structure']);

        return view('payroll.entries.show', [
            'entry' => $entry,
            'modes' => collect(PaymentMode::cases())->map(fn ($m) => ['value' => $m->value, 'label' => $m->label(), 'ref' => $m->requiresReference()]),
        ]);
    }

    public function refresh(PayrollEntry $entry, PayrollService $payroll): RedirectResponse
    {
        $payroll->refresh($entry);

        return back()->with('success', __('Recalculated from the latest attendance and salary structure.'));
    }

    public function addAdjustment(AdjustmentRequest $request, PayrollEntry $entry, PayrollService $payroll): RedirectResponse
    {
        $payroll->addAdjustment($entry, $request->validated('name'), PayrollComponentKind::from($request->validated('kind')), $request->validated('amount'));

        return back()->with('success', __('Adjustment added.'));
    }

    public function removeAdjustment(PayrollEntry $entry, PayrollEntryLine $line, PayrollService $payroll): RedirectResponse
    {
        $payroll->removeAdjustment($entry, $line);

        return back()->with('success', __('Adjustment removed.'));
    }

    public function pay(PayEntryRequest $request, PayrollEntry $entry, PayrollService $payroll): RedirectResponse
    {
        $entry = $payroll->pay($entry, $request->validated());

        return redirect()->route('payroll.entries.show', $entry)->with('success', 'Salary of '.money($entry->net_pay).' for '.$entry->employee->name.' recorded as paid.');
    }

    public function reverse(ReverseRequest $request, PayrollEntry $entry, PayrollService $payroll): RedirectResponse
    {
        abort_unless($request->user()->can($entry->status === PayrollStatus::Approved ? 'payroll.approve' : 'payroll.manage'), 403);
        $payroll->reverseEntry($entry, $request->user(), $request->validated('reason'));

        return redirect()->route('payroll.runs.show', $entry->payroll_run_id)->with('success', __('Entry reversed. It is kept for history and can be generated again.'));
    }

    public function payslip(PayrollEntry $entry): Response
    {
        $this->authorize('view', $entry);

        // pay is sensitive: browsers and proxies must not keep a copy
        return response()->view('payroll.payslip', ['entry' => $this->forDocument($entry), 'pdf' => false])->header('Cache-Control', 'private, no-store');
    }

    public function payslipPdf(PayrollEntry $entry): Response
    {
        $this->authorize('view', $entry);
        $entry = $this->forDocument($entry);

        return Pdf::loadView('payroll.payslip', ['entry' => $entry, 'pdf' => true])
            ->setPaper('a4')
            ->download('payslip-'.Str::slug($entry->employee->employee_code).'-'.$entry->period_month->format('Y-m').'.pdf');
    }

    /** The signed-in person's own approved or paid payslips (needs payroll.self and an employee record linked to their login). */
    public function my(Request $request): View
    {
        $entries = PayrollEntry::query()
            ->whereHas('employee', fn ($q) => $q->withTrashed()->where('user_id', $request->user()->id))
            ->whereIn('status', [PayrollStatus::Approved->value, PayrollStatus::Paid->value])
            ->with('employee')->orderByDesc('period_month')->get();

        return view('payroll.my', ['entries' => $entries]);
    }

    private function forDocument(PayrollEntry $entry): PayrollEntry
    {
        return $entry->load(['employee', 'run', 'lines', 'salaryPayment', 'branch']);
    }
}
