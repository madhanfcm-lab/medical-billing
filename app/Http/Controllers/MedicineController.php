<?php

namespace App\Http\Controllers;

use App\Http\Requests\Medicines\MedicineRequest;
use App\Models\InventoryItem;
use App\Models\Medicine;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The clinic's prescribing catalogue. It only describes medicines for prescribing; it never moves stock or sells anything. A medicine is switched
 * off, never deleted, because prescriptions refer to it. Every query is limited to the signed-in clinic.
 */
class MedicineController extends Controller
{
    public function index(Request $request): View
    {
        $query = Medicine::query()->with('inventoryItem:id,name,sku')->orderBy('name')->orderBy('strength');
        if (($term = trim((string) $request->query('q'))) !== '') {
            $query->search($term);
        }
        $show = (string) $request->query('show', 'active');
        if ($show === 'active') {
            $query->active();
        } elseif ($show === 'inactive') {
            $query->where('is_active', false);
        }

        return view('medicines.index', [
            'medicines' => $query->paginate(25)->withQueryString(), 'q' => $term, 'show' => $show,
            'items' => $request->user()->can('inventory.view') ? InventoryItem::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'sku']) : collect(),
            'linked' => Medicine::query()->whereNotNull('inventory_item_id')->pluck('inventory_item_id')->all(),
        ]);
    }

    public function store(MedicineRequest $request): RedirectResponse
    {
        $medicine = new Medicine($request->safe()->except('inventory_item_id'));
        if ($request->user()->can('inventory.view')) {
            $medicine->inventory_item_id = $request->validated('inventory_item_id') ?: null;
        }
        $medicine->save();

        return redirect()->route('medicines.index')->with('success', __(':v1 added to the catalogue.', ['v1' => $medicine->displayName()]));
    }

    public function update(MedicineRequest $request, Medicine $medicine): RedirectResponse
    {
        $medicine->fill($request->safe()->except('inventory_item_id'));
        if ($request->user()->can('inventory.view')) {
            $medicine->inventory_item_id = $request->validated('inventory_item_id') ?: null;
        }
        $medicine->save();

        return redirect()->route('medicines.index', ['show' => 'all'])->with('success', __(':v1 updated.', ['v1' => $medicine->displayName()]));
    }

    public function toggle(Request $request, Medicine $medicine): RedirectResponse
    {
        abort_unless($request->user()->can('prescriptions.manage'), 403);
        $medicine->update(['is_active' => ! $medicine->is_active]);

        return back()->with('success', $medicine->is_active ? __(':v1 is in use again.', ['v1' => $medicine->displayName()]) : __(':v1 switched off. It stays on earlier prescriptions.', ['v1' => $medicine->displayName()]));
    }

    /** Type-ahead for the prescription form: active medicines of this clinic matching the text, never more than 15. */
    public function search(Request $request): JsonResponse
    {
        $term = trim((string) $request->query('q'));
        if (mb_strlen($term) < 2) {
            return response()->json([]);
        }

        return response()->json(
            Medicine::query()->active()->search($term)->orderBy('name')->orderBy('strength')->limit(15)->get()->map(fn (Medicine $m) => [
                'id' => $m->id, 'label' => $m->displayName(), 'name' => $m->displayName(), 'generic' => $m->generic_name, 'strength' => $m->strength,
                'dosage_form' => $m->dosage_form, 'route' => $m->route, 'unit' => $m->unit,
            ])
        );
    }
}
