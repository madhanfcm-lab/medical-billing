<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\Api\ListDentalPlansRequest;
use App\Http\Resources\Api\DentalPlanResource;
use App\Models\DentalPlan;
use App\Models\Patient;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class DentalPlanController extends ApiController
{
    private const WITH = ['patient:id,uhid,name,phone', 'doctor:id,name,specialization'];

    /** Treatment plans of patients you may see (a doctor: patients they have treated). Plans only: findings, notes and X-ray / consent files stay on the web. */
    public function index(ListDentalPlansRequest $request): AnonymousResourceCollection
    {
        $v = $request->validated();
        $dir = $request->direction();

        $plans = DentalPlan::query()->with(self::WITH)
            ->whereIn('patient_id', Patient::query()->visibleTo($request->user())->select('patients.id'))
            ->when($v['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when($v['patient_id'] ?? null, fn ($q, $id) => $q->where('patient_id', $id))
            ->when($v['doctor_id'] ?? null, fn ($q, $id) => $q->where('doctor_id', $id))
            ->orderBy('id', $dir)
            ->paginate($request->perPage())->withQueryString();

        return DentalPlanResource::collection($plans);
    }

    public function show(string $id): DentalPlanResource
    {
        $plan = $this->find(DentalPlan::class, $id, [...self::WITH, 'items.service', 'items.doctor', 'items.invoice']);
        $this->authorize('view', $plan);

        return new DentalPlanResource($plan);
    }
}
