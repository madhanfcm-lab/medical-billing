<?php

namespace App\Http\Controllers\Consultations;

use App\Enums\TherapyPlanStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Therapy\TherapyPlanRequest;
use App\Http\Requests\Therapy\TherapySessionRequest;
use App\Models\Doctor;
use App\Models\Patient;
use App\Models\TherapyPlan;
use App\Models\TherapySession;
use App\Models\Visit;
use App\Services\Consultation\TherapyService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Physiotherapy therapy plans and their sessions. The whole controller sits behind the physiotherapy specialty gate (routes file). */
class TherapyController extends Controller
{
    public function __construct(private readonly TherapyService $therapy) {}

    public function index(Request $request): View
    {
        abort_unless($request->user()->can('consultations.view'), 403);
        $request->validate(['status' => ['nullable', Rule::enum(TherapyPlanStatus::class)], 'q' => ['nullable', 'string', 'max:100']]);

        $plans = TherapyPlan::query()->with(['patient:id,uhid,name', 'doctor:id,name'])->withCount('sessions')
            ->whereIn('patient_id', Patient::query()->visibleTo($request->user())->select('patients.id'))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
            ->when($request->filled('q'), fn ($q) => $q->whereHas('patient', fn ($p) => $p->search((string) $request->input('q'))))
            ->latest('id')->paginate(20)->withQueryString();

        return view('therapy.index', ['plans' => $plans, 'statuses' => TherapyPlanStatus::cases()]);
    }

    public function show(Patient $patient, TherapyPlan $plan): View
    {
        $this->owned($plan, $patient);
        $this->authorize('view', $plan);
        $plan->load(['sessions.doctor:id,name', 'doctor:id,name', 'visit:id,visit_date']);

        return view('therapy.show', [
            'patient' => $patient, 'plan' => $plan, 'progress' => $this->therapy->progress($plan), 'modalities' => $this->therapy->modalities(),
            'canManage' => $this->canManage($plan), 'doctors' => Doctor::query()->active()->orderBy('name')->get(['id', 'name']),
            'visits' => Visit::query()->where('patient_id', $patient->id)->latest('visit_date')->limit(30)->get(['id', 'visit_date']),
            'statuses' => TherapyPlanStatus::cases(),
        ]);
    }

    public function store(TherapyPlanRequest $request, Patient $patient): RedirectResponse
    {
        $plan = $this->therapy->createPlan($patient, $request->validated());

        return redirect()->route('therapy.plans.show', [$patient, $plan])->with('success', __('Therapy plan created.'));
    }

    public function update(TherapyPlanRequest $request, Patient $patient, TherapyPlan $plan): RedirectResponse
    {
        $this->therapy->updatePlan($plan, $request->validated());

        return redirect()->route('therapy.plans.show', [$patient, $plan])->with('success', __('Therapy plan updated.'));
    }

    public function status(Request $request, Patient $patient, TherapyPlan $plan): RedirectResponse
    {
        $this->owned($plan, $patient);
        $this->authorize('manage', $plan);
        $data = $request->validate(['status' => ['required', Rule::enum(TherapyPlanStatus::class)]]);
        $this->therapy->setStatus($plan, TherapyPlanStatus::from($data['status']));

        return redirect()->route('therapy.plans.show', [$patient, $plan])->with('success', __('Plan marked :s.', ['s' => mb_strtolower(TherapyPlanStatus::from($data['status'])->label())]));
    }

    public function storeSession(TherapySessionRequest $request, Patient $patient, TherapyPlan $plan): RedirectResponse
    {
        $session = $this->therapy->addSession($plan, $request->validated());

        return redirect()->route('therapy.plans.show', [$patient, $plan])->with('success', __('Session :n recorded.', ['n' => $session->session_no]));
    }

    public function updateSession(TherapySessionRequest $request, Patient $patient, TherapyPlan $plan, TherapySession $session): RedirectResponse
    {
        $this->therapy->updateSession($session, $request->validated());

        return redirect()->route('therapy.plans.show', [$patient, $plan])->with('success', __('Session :n updated.', ['n' => $session->session_no]));
    }

    private function owned(TherapyPlan $plan, Patient $patient): void
    {
        abort_unless((int) $plan->patient_id === (int) $patient->id, 404);
    }

    private function canManage(TherapyPlan $plan): bool
    {
        return (bool) auth()->user()?->can('manage', $plan);
    }
}
