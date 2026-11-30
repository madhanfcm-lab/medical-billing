<?php

namespace App\Http\Controllers;

use App\Enums\PaymentMode;
use App\Enums\Specialty;
use App\Http\Requests\CarePlans\BillCarePlanRequest;
use App\Http\Requests\CarePlans\CarePlanRequest;
use App\Models\CarePlan;
use App\Models\CarePlanItem;
use App\Models\Doctor;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\Service;
use App\Models\Visit;
use App\Services\CarePlanService;
use App\Services\SpecialtyService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Care plans of one patient: write, accept, mark procedures done, cancel, print the estimate, and bill (a separate step). */
class CarePlanController extends Controller
{
    public function __construct(private readonly CarePlanService $plans) {}

    public function index(Patient $patient): View
    {
        $this->authorize('viewCarePlans', $patient);

        return view('care-plans.index', ['patient' => $patient, 'plans' => CarePlan::query()->where('patient_id', $patient->id)->with(['items.invoiceItem', 'doctor'])->latest('id')->get(), 'service' => $this->plans]);
    }

    public function create(Request $request, Patient $patient): View
    {
        $this->authorize('manageCarePlans', $patient);

        return view('care-plans.form', $this->formData($request, $patient, new CarePlan(['specialty' => $request->query('specialty')])));
    }

    public function store(CarePlanRequest $request, Patient $patient): RedirectResponse
    {
        $plan = $this->plans->create($patient, $request->validated(), $request->validated('items'));

        return redirect()->route('care-plans.show', [$patient, $plan])->with('success', __('Plan saved. Nothing has been billed yet.'));
    }

    public function show(Request $request, Patient $patient, CarePlan $plan): View
    {
        $this->authorize('viewCarePlans', $patient);
        $this->owned($plan, $patient);
        $plan->load(['items.invoiceItem.invoice', 'doctor', 'visit']);
        $user = $request->user();

        return view('care-plans.show', [
            'patient' => $patient, 'plan' => $plan, 'totals' => $this->plans->totals($plan), 'modes' => PaymentMode::options(),
            'canManage' => $user->can('manageCarePlans', $patient), 'canBill' => $user->can('billCarePlans', $patient),
        ]);
    }

    public function print(Patient $patient, CarePlan $plan): View
    {
        $this->authorize('viewCarePlans', $patient);
        $this->owned($plan, $patient);

        return view('care-plans.print', ['patient' => $patient, 'plan' => $plan->load(['items', 'doctor']), 'totals' => $this->plans->totals($plan->load('items.invoiceItem'))]);
    }

    public function edit(Request $request, Patient $patient, CarePlan $plan): View|RedirectResponse
    {
        $this->authorize('manageCarePlans', $patient);
        $this->owned($plan, $patient);
        if (! $plan->status->isOpen()) {
            return redirect()->route('care-plans.show', [$patient, $plan])->with('error', __('A completed or cancelled plan cannot be changed.'));
        }

        return view('care-plans.form', $this->formData($request, $patient, $plan->load('items.invoiceItem')));
    }

    public function update(CarePlanRequest $request, Patient $patient, CarePlan $plan): RedirectResponse
    {
        $this->owned($plan, $patient);
        $this->plans->update($plan, $request->validated(), $request->validated('items'));

        return redirect()->route('care-plans.show', [$patient, $plan])->with('success', __('Plan updated.'));
    }

    public function accept(Patient $patient, CarePlan $plan): RedirectResponse
    {
        $this->authorize('manageCarePlans', $patient);
        $this->owned($plan, $patient);
        $this->plans->accept($plan);

        return back()->with('success', __('Marked as accepted by the patient.'));
    }

    public function done(Request $request, Patient $patient, CarePlan $plan, int $item): RedirectResponse
    {
        $this->authorize('manageCarePlans', $patient);
        $this->owned($plan, $patient);
        $date = $request->validate(['done_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today']])['done_on'] ?? null;
        $this->plans->markDone($plan, $this->item($plan, $item), $date);

        return back()->with('success', __('Marked as done.'));
    }

    public function cancelItem(Patient $patient, CarePlan $plan, int $item): RedirectResponse
    {
        $this->authorize('manageCarePlans', $patient);
        $this->owned($plan, $patient);
        $this->plans->cancelItem($plan, $this->item($plan, $item));

        return back()->with('success', __('Procedure cancelled.'));
    }

    public function cancel(Request $request, Patient $patient, CarePlan $plan): RedirectResponse
    {
        $this->authorize('manageCarePlans', $patient);
        $this->owned($plan, $patient);
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:255']], ['reason.required' => __('Say why the plan is being cancelled.')]);
        $this->plans->cancel($plan, $data['reason']);

        return redirect()->route('care-plans.index', $patient)->with('success', __('Plan cancelled.'));
    }

    public function bill(BillCarePlanRequest $request, Patient $patient, CarePlan $plan): RedirectResponse
    {
        $this->owned($plan, $patient);
        $invoice = $this->plans->bill($plan, array_map('intval', $request->validated('items')), $request->safe()->only(['pay_amount', 'pay_mode', 'pay_reference']));

        return redirect()->route('care-plans.show', [$patient, $plan])->with('success', __('Billed on invoice :v1.', ['v1' => $invoice->invoice_number]));
    }

    private function owned(CarePlan $plan, Patient $patient): void
    {
        abort_unless((int) $plan->patient_id === (int) $patient->id, 404);
    }

    private function item(CarePlan $plan, int $id): CarePlanItem
    {
        return $plan->items()->findOrFail($id);
    }

    /** @return array<string, mixed> */
    private function formData(Request $request, Patient $patient, CarePlan $plan): array
    {
        $org = Organization::query()->find(app(SpecialtyService::class)->currentOrganizationId());

        return [
            'patient' => $patient, 'plan' => $plan, 'services' => Service::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'default_price', 'gst_percent']),
            'doctors' => Doctor::active()->orderBy('name')->get(['id', 'name']), 'ownDoctorId' => $request->user()->hasRole('doctor') ? $request->user()->doctorProfile?->id : null,
            'visits' => Visit::query()->where('patient_id', $patient->id)->latest('visit_date')->latest('id')->limit(20)->get(['id', 'visit_date']),
            'specialties' => $org ? app(SpecialtyService::class)->enabledFor($org)->reject(fn ($s) => in_array($s, [Specialty::Dental, Specialty::Custom], true)) : collect(),
        ];
    }
}
