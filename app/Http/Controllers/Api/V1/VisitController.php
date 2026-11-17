<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\Api\ListVisitsRequest;
use App\Http\Resources\Api\VisitResource;
use App\Models\Visit;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class VisitController extends ApiController
{
    private const WITH = ['patient:id,uhid,name,phone', 'doctor:id,name,specialization'];

    /** A doctor sees only their own visits (same rule as the web list and VisitPolicy). */
    public function index(ListVisitsRequest $request): AnonymousResourceCollection
    {
        $v = $request->validated();
        $user = $request->user();
        $dir = $request->direction();

        $visits = Visit::query()->with(self::WITH)
            ->when($user->hasRole('doctor'), fn ($q) => $q->where('doctor_id', $user->doctorProfile?->id ?? 0))
            ->when($v['patient_id'] ?? null, fn ($q, $id) => $q->where('patient_id', $id))
            ->when($v['doctor_id'] ?? null, fn ($q, $id) => $q->where('doctor_id', $id))
            ->when($v['from'] ?? null, fn ($q, $d) => $q->whereDate('visit_date', '>=', $d))
            ->when($v['to'] ?? null, fn ($q, $d) => $q->whereDate('visit_date', '<=', $d))
            ->orderBy('visit_date', $dir)->orderBy('id', $dir)
            ->paginate($request->perPage())->withQueryString();

        return VisitResource::collection($visits);
    }

    public function show(string $id): VisitResource
    {
        $visit = $this->find(Visit::class, $id, self::WITH);
        $this->authorize('view', $visit);

        return new VisitResource($visit);
    }
}
