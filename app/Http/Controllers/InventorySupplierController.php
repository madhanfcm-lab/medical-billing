<?php

namespace App\Http\Controllers;

use App\Http\Requests\Inventory\SupplierRequest;
use App\Models\InventorySupplier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Yajra\DataTables\Facades\DataTables;

class InventorySupplierController extends Controller
{
    public function index(Request $request): View|JsonResponse
    {
        if ($request->ajax()) {
            return DataTables::eloquent(InventorySupplier::query()->withCount('purchases'))
                ->editColumn('name', fn (InventorySupplier $s) => e($s->name))
                ->editColumn('contact_person', fn (InventorySupplier $s) => e($s->contact_person ?? '—'))
                ->editColumn('phone', fn (InventorySupplier $s) => e($s->phone ?? '—'))
                ->editColumn('is_active', fn (InventorySupplier $s) => view('partials.active-badge', ['active' => $s->is_active])->render())
                ->addColumn('actions', fn (InventorySupplier $s) => view('partials.master-actions', [
                    'edit' => route('inventory.suppliers.edit', $s), 'delete' => route('inventory.suppliers.destroy', $s), 'label' => $s->name,
                ])->render())
                ->rawColumns(['is_active', 'actions'])
                ->toJson();
        }

        return view('inventory.suppliers.index');
    }

    public function create(): View
    {
        return view('inventory.suppliers.form', ['supplier' => new InventorySupplier(['is_active' => true])]);
    }

    public function store(SupplierRequest $request): RedirectResponse
    {
        InventorySupplier::create($request->validated());

        return redirect()->route('inventory.suppliers.index')->with('success', __('Supplier added.'));
    }

    public function edit(InventorySupplier $supplier): View
    {
        return view('inventory.suppliers.form', compact('supplier'));
    }

    public function update(SupplierRequest $request, InventorySupplier $supplier): RedirectResponse
    {
        $supplier->update($request->validated());

        return redirect()->route('inventory.suppliers.index')->with('success', __('Supplier updated.'));
    }

    /** A supplier with purchases keeps its history (it is only hidden from the pick-lists); an unused one can go. */
    public function destroy(InventorySupplier $supplier): RedirectResponse
    {
        $supplier->delete();

        return redirect()->route('inventory.suppliers.index')->with('success', __('Supplier deleted. Past purchases keep its name.'));
    }
}
