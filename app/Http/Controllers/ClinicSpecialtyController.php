<?php

namespace App\Http\Controllers;

use App\Models\Organization;
use App\Services\SpecialtyService;
use Illuminate\View\View;

/** A clinic admin's read-only view of the specialties enabled for their clinic (only the platform owner changes them). */
class ClinicSpecialtyController extends Controller
{
    public function index(SpecialtyService $specialties): View
    {
        $organization = Organization::query()->findOrFail($specialties->currentOrganizationId());

        return view('specialties.index', [
            'organization' => $organization,
            'enabled' => $specialties->enabledFor($organization),
            'state' => $organization->specialtyState(),
            'dentalOpen' => $specialties->allows($organization, 'dental'),
        ]);
    }
}
