<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\Api\ListPatientsRequest;
use App\Http\Resources\Api\PatientResource;
use App\Models\Patient;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class PatientController extends ApiController
{
    /** Patients of the branch you work in. A doctor sees only patients they have treated (Patient::visibleTo, as on the web). */
    public function index(ListPatientsRequest $request): AnonymousResourceCollection
    {
        $patients = Patient::query()->visibleTo($request->user())->with('branch:id,name')
            ->search($request->validated('search'))
            ->when($request->validated('gender'), fn ($q, $g) => $q->where('gender', $g))
            ->orderBy('id', $request->direction())
            ->paginate($request->perPage())->withQueryString();

        return PatientResource::collection($patients);
    }

    public function show(Request $request, string $id): PatientResource
    {
        $patient = $this->find(Patient::class, $id, ['branch:id,name']);
        $this->authorize('view', $patient);

        return new PatientResource($patient);
    }
}
