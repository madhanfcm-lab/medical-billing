<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\Api\ListAppointmentsRequest;
use App\Http\Requests\Api\StoreAppointmentRequest;
use App\Http\Resources\Api\AppointmentResource;
use App\Models\Appointment;
use App\Services\AppointmentService;
use App\Support\CurrentBranch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\ValidationException;

class AppointmentController extends ApiController
{
    private const WITH = ['patient:id,uhid,name,phone', 'doctor:id,name,specialization', 'branch:id,name'];

    public function __construct(private readonly AppointmentService $appointments) {}

    /** A doctor sees only their own appointments (Appointment::visibleTo). */
    public function index(ListAppointmentsRequest $request): AnonymousResourceCollection
    {
        $v = $request->validated();
        $dir = $request->direction();

        $appointments = Appointment::query()->visibleTo($request->user())->with(self::WITH)
            ->when($v['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when($v['doctor_id'] ?? null, fn ($q, $id) => $q->where('doctor_id', $id))
            ->when($v['patient_id'] ?? null, fn ($q, $id) => $q->where('patient_id', $id))
            ->when($v['date'] ?? null, fn ($q, $d) => $q->onDate($d))
            ->when($v['from'] ?? null, fn ($q, $d) => $q->whereDate('appointment_date', '>=', $d))
            ->when($v['to'] ?? null, fn ($q, $d) => $q->whereDate('appointment_date', '<=', $d))
            ->orderBy('appointment_date', $dir)->orderBy('appointment_time', $dir)->orderBy('id', $dir)
            ->paginate($request->perPage())->withQueryString();

        return AppointmentResource::collection($appointments);
    }

    public function show(string $id): AppointmentResource
    {
        $appointment = $this->find(Appointment::class, $id, self::WITH);
        $this->authorize('view', $appointment);

        return new AppointmentResource($appointment);
    }

    /** Book a slot. AppointmentService::book applies working hours, breaks, leave, clashes and the branch, exactly as on the web. */
    public function store(StoreAppointmentRequest $request): JsonResponse
    {
        // "All branches" has no single branch to book in. The web files such a booking in the home branch; over the API
        // the client must say where, so nothing lands in a branch by accident.
        if (app(CurrentBranch::class)->isAll()) {
            throw ValidationException::withMessages(['branch' => 'Choose one branch (X-Branch header) to book in.']);
        }

        $appointment = $this->appointments->book($request->details(), $request->boolean('allow_overlap'), $request->newPatient());

        return (new AppointmentResource($appointment->load(self::WITH)))
            ->additional(['message' => 'Appointment booked. It is waiting for the patient to confirm.'])
            ->response()->setStatusCode(201);
    }
}
