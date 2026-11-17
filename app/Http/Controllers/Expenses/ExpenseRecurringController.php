<?php

namespace App\Http\Controllers\Expenses;

use App\Enums\ExpenseFrequency;
use App\Enums\PaymentMode;
use App\Http\Controllers\Controller;
use App\Http\Requests\Expenses\ExpenseRecurringRequest;
use App\Models\ExpenseCategory;
use App\Models\ExpenseRecurring;
use App\Services\ExpenseCategoryService;
use App\Services\ExpenseRecurringService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/** Recurring expense schedules. Route permission: expenses.manage. */
class ExpenseRecurringController extends Controller
{
    public function __construct(private readonly ExpenseRecurringService $recurring) {}

    public function index(): View
    {
        return view('expenses.recurring.index', ['schedules' => ExpenseRecurring::query()->with(['category:id,name', 'branch:id,name'])->withCount('expenses')->orderByDesc('is_active')->orderBy('next_due_date')->get()]);
    }

    public function create(): View
    {
        return view('expenses.recurring.form', $this->formData(new ExpenseRecurring(['payment_method' => PaymentMode::BankTransfer, 'frequency' => ExpenseFrequency::Monthly, 'start_date' => today()])));
    }

    public function store(ExpenseRecurringRequest $request): RedirectResponse
    {
        $schedule = $this->recurring->create($request->validated());
        // anything already due (a start date in the past) is created right away instead of waiting for the nightly run
        $made = $this->recurring->generateDue(only: $schedule);

        return redirect()->route('expenses.recurring.index')->with('success', 'Schedule saved.'.($made ? " {$made} due expense(s) created and sent for approval." : ''));
    }

    public function edit(ExpenseRecurring $recurring): View
    {
        return view('expenses.recurring.form', $this->formData($recurring));
    }

    public function update(ExpenseRecurringRequest $request, ExpenseRecurring $recurring): RedirectResponse
    {
        $this->recurring->update($recurring, $request->validated());

        return redirect()->route('expenses.recurring.index')->with('success', __('Schedule updated. Expenses already created are not changed.'));
    }

    public function toggle(ExpenseRecurring $recurring): RedirectResponse
    {
        $this->recurring->setActive($recurring, ! $recurring->is_active);

        return back()->with('success', 'Schedule '.($recurring->is_active ? 'resumed' : 'paused').'.');
    }

    /** Create whatever is due now for this schedule (same code as the nightly command, so it can never duplicate). */
    public function generate(ExpenseRecurring $recurring): RedirectResponse
    {
        $made = $this->recurring->generateDue(only: $recurring);

        return back()->with('success', $made ? "{$made} expense(s) created and sent for approval." : 'Nothing is due yet.');
    }

    /** @return array<string, mixed> */
    private function formData(ExpenseRecurring $schedule): array
    {
        app(ExpenseCategoryService::class)->ensureDefaultsForCurrentOrganization();

        return [
            'schedule' => $schedule,
            'categories' => ExpenseCategory::query()->where(fn ($q) => $q->active()->orWhere('id', $schedule->expense_category_id))->orderBy('name')->get(['id', 'name']),
            'methods' => PaymentMode::options(),
            'frequencies' => ExpenseFrequency::options(),
        ];
    }
}
