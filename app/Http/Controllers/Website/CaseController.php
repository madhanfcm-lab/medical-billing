<?php

namespace App\Http\Controllers\Website;

use App\Http\Controllers\Controller;
use App\Models\WebsiteCase;
use App\Support\SiteImages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Website → Results: before-and-after cases for the home page slider. Each needs the patient's written consent. */
class CaseController extends Controller
{
    public function index(): View
    {
        return view('website-admin.cases.index', ['cases' => WebsiteCase::query()->orderBy('sort_order')->orderByDesc('id')->get()]);
    }

    public function create(): View
    {
        return view('website-admin.cases.form', ['case' => new WebsiteCase(['is_active' => true, 'sort_order' => (int) WebsiteCase::max('sort_order') + 1])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request, true);
        $before = SiteImages::store($request->file('before'), 1400, 'before');
        try {
            $after = SiteImages::store($request->file('after'), 1400, 'after');
        } catch (\Throwable $e) {
            SiteImages::delete($before);   // do not leave the first picture orphaned
            throw $e;
        }
        $case = new WebsiteCase($data + ['before_path' => $before, 'after_path' => $after]);
        $case->save();

        return redirect()->route('website.cases.index')->with('success', __('Result added to the website.'));
    }

    public function edit(WebsiteCase $case): View
    {
        return view('website-admin.cases.form', ['case' => $case]);
    }

    public function update(Request $request, WebsiteCase $case): RedirectResponse
    {
        $data = $this->validated($request, false);
        $replaced = [];
        $created = [];
        try {
            foreach (['before' => 'before_path', 'after' => 'after_path'] as $field => $column) {
                if ($request->hasFile($field)) {
                    $created[] = $data[$column] = SiteImages::store($request->file($field), 1400, $field);
                    $replaced[] = $case->$column;
                }
            }
        } catch (\Throwable $e) {
            array_map([SiteImages::class, 'delete'], $created);   // keep nothing half-saved
            throw $e;
        }
        $case->update($data);
        foreach ($replaced as $old) {
            SiteImages::delete($old);   // the old pictures go only once the new ones are saved
        }

        return redirect()->route('website.cases.index')->with('success', __('Result updated.'));
    }

    public function destroy(WebsiteCase $case): RedirectResponse
    {
        SiteImages::delete($case->before_path);
        SiteImages::delete($case->after_path);
        $case->delete();

        return redirect()->route('website.cases.index')->with('success', __('Result removed.'));
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, bool $creating): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'treatment' => ['nullable', 'string', 'max:120'],
            'note' => ['nullable', 'string', 'max:200'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
            'consent_given' => ['accepted'],
            'before' => [$creating ? 'required' : 'nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:8192'],
            'after' => [$creating ? 'required' : 'nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:8192'],
        ], [
            'consent_given.accepted' => 'Tick the box to confirm you have the patient\'s written consent. Without it the result cannot be shown.',
            'before.required' => 'Add the “before” photo.', 'after.required' => 'Add the “after” photo.',
        ]);

        return [
            'title' => $data['title'], 'treatment' => $data['treatment'] ?? null, 'note' => $data['note'] ?? null, 'sort_order' => (int) ($data['sort_order'] ?? 0),
            'consent_given' => true, 'is_active' => $request->boolean('is_active'),
        ];
    }
}
