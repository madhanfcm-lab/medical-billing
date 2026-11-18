<?php

namespace App\Http\Controllers\Platform;

use App\Enums\Specialty;
use App\Http\Controllers\Controller;
use App\Http\Requests\Platform\ReviewSpecialtyRequest;
use App\Http\Requests\Platform\UpdateSpecialtiesRequest;
use App\Models\Organization;
use App\Services\SpecialtyService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/** The platform owner's specialty screens: enable or disable specialties per clinic, and the review list (PLAN 5.1). */
class SpecialtyController extends Controller
{
    public function __construct(private readonly SpecialtyService $specialties) {}

    /** Every clinic whose specialty is only an unconfirmed suggestion, with the evidence the backfill found. */
    public function review(): View
    {
        abort_unless(auth()->user()->can('platform'), 403);

        $rows = $this->specialties->pendingReview()->map(fn (Organization $o) => [
            'organization' => $o, 'evidence' => $this->specialties->evidence($o), 'enabled' => $this->specialties->enabledFor($o),
        ]);

        return view('platform.specialty-review', ['rows' => $rows, 'options' => Specialty::options()]);
    }

    public function reviewAction(ReviewSpecialtyRequest $request, Organization $organization): RedirectResponse
    {
        $this->specialties->review($organization, $request->input('action'), Specialty::tryFrom((string) $request->input('specialty')), $request->boolean('disable_dental'));

        return redirect()->route('platform.specialties.review')->with('success', __(':name: specialty confirmed.', ['name' => $organization->name]));
    }

    public function edit(Organization $organization): View
    {
        abort_unless(auth()->user()->can('platform'), 403);

        return view('platform.specialties', [
            'organization' => $organization,
            'enabled' => $this->specialties->enabledFor($organization)->map->value->all(),
            'state' => $organization->specialtyState(),
            'dentalRecords' => $this->specialties->dentalRecordCount($organization),
            'evidence' => $this->specialties->evidence($organization),
        ]);
    }

    public function update(UpdateSpecialtiesRequest $request, Organization $organization): RedirectResponse
    {
        $this->specialties->update($organization, $request->input('specialties'), $request->input('primary_specialty'));

        return redirect()->route('platform.organizations.specialties.edit', $organization)->with('success', __('Specialties saved for :name.', ['name' => $organization->name]));
    }
}
