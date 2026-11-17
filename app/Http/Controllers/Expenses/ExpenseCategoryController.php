<?php

namespace App\Http\Controllers\Expenses;

use App\Http\Controllers\Controller;
use App\Http\Requests\Expenses\ExpenseCategoryRequest;
use App\Models\ExpenseCategory;
use App\Services\ExpenseCategoryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/** Categories are never deleted (expenses refer to them): they are deactivated. Route permission: expenses.manage. */
class ExpenseCategoryController extends Controller
{
    public function __construct(private readonly ExpenseCategoryService $categories) {}

    public function index(): View
    {
        $this->categories->ensureDefaultsForCurrentOrganization();

        return view('expenses.categories', [
            'categories' => ExpenseCategory::query()->withCount('expenses')->orderByDesc('is_active')->orderBy('name')->get(),
            'edit' => null,
        ]);
    }

    public function store(ExpenseCategoryRequest $request): RedirectResponse
    {
        $this->categories->create($request->validated());

        return redirect()->route('expenses.categories.index')->with('success', __('Category added.'));
    }

    public function edit(ExpenseCategory $category): View
    {
        return view('expenses.categories', [
            'categories' => ExpenseCategory::query()->withCount('expenses')->orderByDesc('is_active')->orderBy('name')->get(),
            'edit' => $category,
        ]);
    }

    public function update(ExpenseCategoryRequest $request, ExpenseCategory $category): RedirectResponse
    {
        $this->categories->update($category, $request->validated());

        return redirect()->route('expenses.categories.index')->with('success', __('Category updated.'));
    }

    public function toggle(ExpenseCategory $category): RedirectResponse
    {
        $this->categories->setActive($category, ! $category->is_active);

        return redirect()->route('expenses.categories.index')->with('success', 'Category '.($category->is_active ? 'activated' : 'deactivated').'.');
    }
}
