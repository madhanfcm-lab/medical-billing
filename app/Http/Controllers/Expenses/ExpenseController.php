<?php

namespace App\Http\Controllers\Expenses;

use App\Enums\ExpenseStatus;
use App\Enums\PaymentMode;
use App\Http\Controllers\Controller;
use App\Http\Requests\Expenses\ExpenseNoteRequest;
use App\Http\Requests\Expenses\ExpenseRequest;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Services\ExpenseCategoryService;
use App\Services\ExpenseService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Yajra\DataTables\Facades\DataTables;

class ExpenseController extends Controller
{
    public function __construct(private readonly ExpenseService $expenses) {}

    public function index(Request $request): View|JsonResponse
    {
        $this->authorize('viewAny', Expense::class);

        if ($request->ajax()) {
            $filtered = fn () => Expense::query()
                ->when($request->filled('status') && ExpenseStatus::tryFrom((string) $request->input('status')), fn ($q) => $q->where('expenses.status', $request->input('status')))
                ->when($request->filled('category_id'), fn ($q) => $q->where('expenses.expense_category_id', $request->integer('category_id')))
                ->when($request->filled('from') && strtotime((string) $request->input('from')), fn ($q) => $q->whereDate('expenses.expense_date', '>=', $request->input('from')))
                ->when($request->filled('to') && strtotime((string) $request->input('to')), fn ($q) => $q->whereDate('expenses.expense_date', '<=', $request->input('to')));

            return DataTables::eloquent($filtered()->with(['category:id,name', 'branch:id,name'])->select('expenses.*'))
                ->editColumn('expense_date', fn (Expense $e) => format_date($e->expense_date))
                ->addColumn('category', fn (Expense $e) => e($e->category?->name))
                ->addColumn('branch', fn (Expense $e) => e($e->branch?->name))
                ->addColumn('payee_ref', fn (Expense $e) => e($e->payee ?? '—').($e->reference_no ? '<div class="small text-muted">'.e($e->reference_no).'</div>' : ''))
                ->editColumn('amount', fn (Expense $e) => money($e->amount))
                ->editColumn('status', fn (Expense $e) => '<span class="badge '.$e->status->badge().'">'.e($e->status->label()).'</span>'.($e->expense_recurring_id ? ' <i class="bi bi-arrow-repeat text-muted" title="Recurring"></i>' : '').($e->hasReceipt() ? ' <i class="bi bi-paperclip text-muted" title="Receipt attached"></i>' : ''))
                ->addColumn('actions', fn (Expense $e) => '<a href="'.route('expenses.show', $e).'" class="btn btn-sm btn-outline-primary" title="Open"><i class="bi bi-eye"></i></a>')
                ->filterColumn('payee_ref', fn ($q, $kw) => $q->where(fn ($w) => $w->where('expenses.payee', 'like', "%{$kw}%")->orWhere('expenses.reference_no', 'like', "%{$kw}%")->orWhere('expenses.description', 'like', "%{$kw}%")))
                ->filterColumn('category', fn ($q, $kw) => $q->whereHas('category', fn ($c) => $c->where('name', 'like', "%{$kw}%")))
                ->orderColumn('category', fn ($q, $dir) => $q->orderBy('expenses.expense_category_id', $dir))
                ->orderColumn('branch', fn ($q, $dir) => $q->orderBy('expenses.branch_id', $dir))
                ->orderColumn('payee_ref', fn ($q, $dir) => $q->orderBy('expenses.payee', $dir))
                ->with('total', fn () => money($filtered()->sum('expenses.amount')))
                ->with('approved_total', fn () => money($filtered()->approved()->sum('expenses.amount')))
                ->rawColumns(['payee_ref', 'status', 'actions'])
                ->toJson();
        }

        app(ExpenseCategoryService::class)->ensureDefaultsForCurrentOrganization();

        return view('expenses.index', [
            'categories' => ExpenseCategory::query()->orderBy('name')->get(['id', 'name']),
            'statuses' => ExpenseStatus::options(),
            'pendingApproval' => $request->user()->can('expenses.approve') ? Expense::query()->where('status', ExpenseStatus::Submitted->value)->count() : 0,
        ]);
    }

    public function create(Request $request): View
    {
        $this->authorize('create', Expense::class);

        return view('expenses.form', $this->formData(new Expense(['expense_date' => today(), 'payment_method' => PaymentMode::Cash])));
    }

    public function store(ExpenseRequest $request): RedirectResponse
    {
        $expense = $this->expenses->create($request->expenseData(), $request->file('receipt'), $request->input('action', ExpenseService::ACTION_DRAFT), $request->user());

        return redirect()->route('expenses.show', $expense)->with('success', 'Expense of '.money($expense->amount).' saved as '.$expense->status->label().'.');
    }

    public function show(Expense $expense): View
    {
        $this->authorize('view', $expense);

        return view('expenses.show', [
            'expense' => $expense->load(['category', 'branch', 'recurring', 'submitter', 'reviewer', 'creator']),
            'history' => $expense->activities()->with('user')->limit(50)->get(),
        ]);
    }

    public function edit(Expense $expense): View
    {
        $this->authorize('update', $expense);

        return view('expenses.form', $this->formData($expense));
    }

    public function update(ExpenseRequest $request, Expense $expense): RedirectResponse
    {
        $expense = $this->guard(fn () => $this->expenses->update($expense, $request->expenseData(), $request->file('receipt'), $request->boolean('remove_receipt'), $request->input('action', ExpenseService::ACTION_DRAFT), $request->user()));

        return redirect()->route('expenses.show', $expense)->with('success', 'Expense updated ('.$expense->status->label().').');
    }

    public function destroy(Expense $expense): RedirectResponse
    {
        $this->authorize('delete', $expense);
        $this->guard(fn () => $this->expenses->delete($expense));

        return redirect()->route('expenses.index')->with('success', __('Expense deleted. The audit log keeps its history.'));
    }

    public function submit(Request $request, Expense $expense): RedirectResponse
    {
        $this->authorize('submit', $expense);
        $this->guard(fn () => $this->expenses->submit($expense, $request->user()));

        return back()->with('success', __('Submitted for approval.'));
    }

    public function approve(Request $request, Expense $expense): RedirectResponse
    {
        $this->authorize('approve', $expense);
        $this->guard(fn () => $this->expenses->approve($expense, $request->user()));

        return back()->with('success', __('Expense approved. It now counts in the reports.'));
    }

    public function reject(ExpenseNoteRequest $request, Expense $expense): RedirectResponse
    {
        $this->authorize('reject', $expense);
        $this->guard(fn () => $this->expenses->reject($expense, $request->user(), $request->validated('note')));

        return back()->with('success', __('Expense rejected and returned for correction.'));
    }

    public function reverse(ExpenseNoteRequest $request, Expense $expense): RedirectResponse
    {
        $this->authorize('reverse', $expense);
        $this->guard(fn () => $this->expenses->reverseApproval($expense, $request->user(), $request->validated('note')));

        return back()->with('success', __('Approval reversed. The expense is a draft again and no longer counts.'));
    }

    /** Authorized download of the private receipt (inline for viewing, ?download=1 to save). */
    public function receipt(Request $request, Expense $expense): StreamedResponse
    {
        $this->authorize('view', $expense);
        abort_unless($expense->hasReceipt() && Storage::disk(ExpenseService::DISK)->exists($expense->receipt_path), 404);

        return Storage::disk(ExpenseService::DISK)->response(
            $expense->receipt_path,
            $expense->receipt_name ?: 'receipt',
            ['Content-Type' => $expense->receipt_mime ?: 'application/octet-stream', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store'],
            $request->boolean('download') ? 'attachment' : 'inline',
        );
    }

    /** Turn a workflow refusal (wrong state) into a friendly message instead of an error page. */
    private function guard(callable $do): mixed
    {
        try {
            return $do();
        } catch (ValidationException $e) {
            if ($e->errors() && array_key_first($e->errors()) === 'status') {
                abort(redirect()->back()->with('error', $e->errors()['status'][0]));
            }
            throw $e;
        }
    }

    /** @return array<string, mixed> */
    private function formData(Expense $expense): array
    {
        app(ExpenseCategoryService::class)->ensureDefaultsForCurrentOrganization();

        return [
            'expense' => $expense,
            'categories' => ExpenseCategory::query()->where(fn ($q) => $q->active()->orWhere('id', $expense->expense_category_id))->orderBy('name')->get(['id', 'name', 'slug']),
            'methods' => PaymentMode::options(),
            'canApproveOwn' => auth()->user()->can('approveOwn', Expense::class),
        ];
    }
}
