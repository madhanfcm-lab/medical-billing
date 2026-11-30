<?php

namespace App\Http\Controllers;

use App\Enums\InvestigationCategory;
use App\Http\Requests\Investigations\InvestigationCatalogueRequest;
use App\Models\Investigation;
use App\Models\Service;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The clinic's catalogue of tests. It describes tests for requesting; it never bills anything. A test is switched off, never deleted. */
class InvestigationCatalogueController extends Controller
{
    public function index(Request $request): View
    {
        $query = Investigation::query()->with('service')->orderBy('category')->orderBy('name');
        if (($term = trim((string) $request->query('q'))) !== '') {
            $query->search($term);
        }
        $show = (string) $request->query('show', 'active');
        if ($show === 'active') {
            $query->active();
        } elseif ($show === 'inactive') {
            $query->where('is_active', false);
        }

        return view('investigations.catalogue', [
            'tests' => $query->paginate(25)->withQueryString(), 'q' => $term, 'show' => $show, 'categories' => InvestigationCategory::options(),
            'services' => Service::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'default_price', 'gst_percent']),
        ]);
    }

    public function store(InvestigationCatalogueRequest $request): RedirectResponse
    {
        $test = new Investigation($request->safe()->except('service_id'));
        $test->service_id = $request->validated('service_id') ?: null;
        $test->save();

        return redirect()->route('investigations.catalogue.index')->with('success', __(':v1 added to the catalogue.', ['v1' => $test->name]));
    }

    public function update(InvestigationCatalogueRequest $request, Investigation $investigation): RedirectResponse
    {
        $investigation->fill($request->safe()->except('service_id'));
        $investigation->service_id = $request->validated('service_id') ?: null;
        $investigation->save();

        return redirect()->route('investigations.catalogue.index', ['show' => 'all'])->with('success', __(':v1 updated.', ['v1' => $investigation->name]));
    }

    public function toggle(Request $request, Investigation $investigation): RedirectResponse
    {
        abort_unless($request->user()->can('investigations.manage'), 403);
        $investigation->update(['is_active' => ! $investigation->is_active]);

        return back()->with('success', $investigation->is_active ? __(':v1 is in use again.', ['v1' => $investigation->name]) : __(':v1 switched off. It stays on earlier requests.', ['v1' => $investigation->name]));
    }
}
