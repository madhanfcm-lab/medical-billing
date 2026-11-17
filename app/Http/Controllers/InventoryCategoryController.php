<?php

namespace App\Http\Controllers;

use App\Http\Requests\Inventory\CategoryRequest;
use App\Models\InventoryCategory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Yajra\DataTables\Facades\DataTables;

class InventoryCategoryController extends Controller
{
    public function index(Request $request): View|JsonResponse
    {
        if ($request->ajax()) {
            return DataTables::eloquent(InventoryCategory::query()->withCount('items'))
                ->editColumn('name', fn (InventoryCategory $c) => e($c->name))
                ->editColumn('description', fn (InventoryCategory $c) => e($c->description ?? '—'))
                ->editColumn('is_active', fn (InventoryCategory $c) => view('partials.active-badge', ['active' => $c->is_active])->render())
                ->addColumn('actions', fn (InventoryCategory $c) => view('partials.master-actions', [
                    'edit' => route('inventory.categories.edit', $c), 'delete' => route('inventory.categories.destroy', $c), 'label' => $c->name,
                ])->render())
                ->orderColumn('items_count', fn ($q, $dir) => $q->orderBy('items_count', $dir))
                ->rawColumns(['is_active', 'actions'])
                ->toJson();
        }

        return view('inventory.categories.index');
    }

    public function create(): View
    {
        return view('inventory.categories.form', ['category' => new InventoryCategory(['is_active' => true])]);
    }

    public function store(CategoryRequest $request): RedirectResponse
    {
        InventoryCategory::create($request->validated());

        return redirect()->route('inventory.categories.index')->with('success', __('Category added.'));
    }

    public function edit(InventoryCategory $category): View
    {
        return view('inventory.categories.form', compact('category'));
    }

    public function update(CategoryRequest $request, InventoryCategory $category): RedirectResponse
    {
        $category->update($request->validated());

        return redirect()->route('inventory.categories.index')->with('success', __('Category updated.'));
    }

    public function destroy(InventoryCategory $category): RedirectResponse
    {
        if ($category->items()->exists()) {
            return back()->with('error', __('This category still has items. Mark it inactive instead, or move the items first.'));
        }
        $category->delete();

        return redirect()->route('inventory.categories.index')->with('success', __('Category deleted.'));
    }
}
