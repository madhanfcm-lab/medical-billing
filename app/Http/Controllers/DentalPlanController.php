<?php

namespace App\Http\Controllers;

use App\Enums\DentalPriority;
use App\Enums\DentalStatus;
use App\Http\Requests\Dental\BillItemsRequest;
use App\Http\Requests\Dental\ChangeStatusRequest;
use App\Http\Requests\Dental\ItemRequest;
use App\Http\Requests\Dental\StorePlanRequest;
use App\Http\Requests\Dental\UpdatePlanRequest;
use App\Models\DentalAttachment;
use App\Models\DentalNote;
use App\Models\DentalPlan;
use App\Models\DentalPlanItem;
use App\Models\Doctor;
use App\Models\Patient;
use App\Models\Service;
use App\Services\DentalBillingService;
use App\Services\DentalPlanService;
use App\Support\DentalNotation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Yajra\DataTables\Facades\DataTables;

class DentalPlanController extends Controller
{
    public function __construct(private readonly DentalPlanService $plans, private readonly DentalBillingService $billing) {}

    /** Every treatment plan the user may see (doctors: their own patients), with a status filter. */
    public function index(Request $request): View|JsonResponse
    {
        if ($request->ajax()) {
            $query = DentalPlan::query()->select('dental_plans.*')
                ->whereIn('patient_id', Patient::query()->visibleTo($request->user())->select('patients.id'))
                ->with(['patient:id,uhid,name,phone', 'doctor:id,name'])
                ->withSum(['items as gross' => fn ($q) => $q->notCancelled()], 'estimated_price')
                ->withSum(['items as disc' => fn ($q) => $q->notCancelled()], 'discount_amount')
                ->withCount(['items as live_count' => fn ($q) => $q->notCancelled(), 'items as done_count' => fn ($q) => $q->where('status', DentalStatus::Completed->value)])
                ->when($request->filled('status') && DentalStatus::tryFrom((string) $request->input('status')), fn ($q) => $q->where('status', $request->input('status')))
                ->when($request->filled('doctor_id'), fn ($q) => $q->where('doctor_id', $request->integer('doctor_id')));

            return DataTables::eloquent($query)
                ->addColumn('patient', fn (DentalPlan $p) => '<a href="'.route('dental.show', $p->patient_id).'" class="fw-semibold">'.e($p->patient->name).'</a><div class="small text-muted">'.e($p->patient->uhid).'</div>')
                ->editColumn('title', fn (DentalPlan $p) => '<a href="'.route('dental.plans.show', [$p->patient_id, $p]).'">'.e($p->title).'</a>')
                ->addColumn('doctor', fn (DentalPlan $p) => e($p->doctor?->name ?? '—'))
                ->editColumn('status', fn (DentalPlan $p) => '<span class="badge '.$p->status->badge().'">'.$p->status->label().'</span>')
                ->addColumn('progress', fn (DentalPlan $p) => $p->done_count.' of '.$p->live_count.' done')
                ->addColumn('total', fn (DentalPlan $p) => money(from_paise(max(to_paise($p->gross) - to_paise($p->disc), 0))))
                ->editColumn('target_date', fn (DentalPlan $p) => $p->target_date ? format_date($p->target_date) : '—')
                ->addColumn('actions', fn (DentalPlan $p) => '<a class="btn btn-sm btn-light" href="'.route('dental.plans.show', [$p->patient_id, $p]).'">Open</a>')
                ->filterColumn('patient', fn ($q, $kw) => $q->whereHas('patient', fn ($p) => $p->search($kw)))
                ->filterColumn('title', fn ($q, $kw) => $q->where('title', 'like', '%'.addcslashes($kw, '%_\\').'%'))
                ->orderColumn('patient', fn ($q, $dir) => $q->orderBy('patient_id', $dir))
                ->orderColumn('doctor', fn ($q, $dir) => $q->orderBy('doctor_id', $dir))
                ->rawColumns(['patient', 'title', 'status', 'actions'])
                ->toJson();
        }

        return view('dental.plans.index', ['statuses' => DentalStatus::cases(), 'doctors' => Doctor::active()->orderBy('name')->get(['id', 'name'])]);
    }

    public function create(Patient $patient, Request $request): View
    {
        $this->authorize('manage', [DentalPlan::class, $patient]);

        return view('dental.plans.create', $this->formData($patient) + [
            'plan' => new DentalPlan(['doctor_id' => $request->user()->doctorProfile?->id]),
            'prefillTeeth' => DentalNotation::normalize(array_filter([(string) $request->query('tooth')])),
        ]);
    }

    public function store(StorePlanRequest $request, Patient $patient): RedirectResponse
    {
        $plan = $this->plans->create($patient, $request->validated());

        return redirect()->route('dental.plans.show', [$patient, $plan])->with('success', __('Treatment plan created.'));
    }

    public function show(Patient $patient, DentalPlan $plan): View
    {
        $this->authorize('open', [DentalPlan::class, $patient]);
        $this->belongs($patient, $plan);
        $user = request()->user();
        $plan->load(['doctor:id,name', 'items.service:id,name', 'items.doctor:id,name', 'items.invoice:id,invoice_number,status', 'items.visit:id,visit_date']);
        $plan->items->each->setRelation('plan', $plan);

        return view('dental.plans.show', $this->formData($patient) + [
            'plan' => $plan,
            'notes' => DentalNote::query()->where('dental_plan_id', $plan->id)->with('doctor:id,name')->latest('noted_on')->latest('id')->get(),
            'attachments' => $user->can('files', [DentalPlan::class, $patient])
                ? DentalAttachment::query()->where('dental_plan_id', $plan->id)->latest('taken_on')->get() : null,
            'canManage' => $user->can('manage', [DentalPlan::class, $patient]),
            'canBill' => $user->can('bill', [DentalPlan::class, $patient]),
            'statuses' => DentalStatus::cases(),
            'visits' => $patient->visits()->latest('visit_date')->latest('id')->limit(20)->get(['id', 'visit_date']),
        ]);
    }

    public function update(UpdatePlanRequest $request, Patient $patient, DentalPlan $plan): RedirectResponse
    {
        $this->belongs($patient, $plan);
        $this->plans->update($plan, $request->validated());

        return back()->with('success', __('Plan updated.'));
    }

    public function cancelRemaining(Request $request, Patient $patient, DentalPlan $plan): RedirectResponse
    {
        $this->authorize('manage', [DentalPlan::class, $patient]);
        $this->belongs($patient, $plan);
        $n = $this->plans->cancelRemaining($plan);

        return back()->with('success', $n ? "{$n} open procedure(s) cancelled." : 'Nothing was open to cancel.');
    }

    public function storeItem(ItemRequest $request, Patient $patient, DentalPlan $plan): RedirectResponse
    {
        $this->belongs($patient, $plan);
        $this->plans->addItem($plan, $request->validated());

        return back()->with('success', __('Procedure added to the plan.'));
    }

    public function updateItem(ItemRequest $request, Patient $patient, DentalPlanItem $item): RedirectResponse
    {
        abort_unless($item->patient_id === $patient->id, 404);
        $this->plans->updateItem($item, $request->validated());

        return back()->with('success', __('Procedure updated.'));
    }

    public function changeStatus(ChangeStatusRequest $request, Patient $patient, DentalPlanItem $item): RedirectResponse
    {
        abort_unless($item->patient_id === $patient->id, 404);
        $this->plans->changeStatus($item, DentalStatus::from($request->validated('status')), $request->validated('completed_on'), $request->validated('visit_id'));

        return back()->with('success', __('Status updated.'));
    }

    public function bill(BillItemsRequest $request, Patient $patient): RedirectResponse
    {
        $invoice = $this->billing->bill($patient, $request->validated('items'), $request->validated('invoice_date'), $request->validated('notes'));

        return redirect()->route('invoices.show', $invoice)->with('success', "Bill {$invoice->invoice_number} created from the treatment plan. Collect payment as usual.");
    }

    private function belongs(Patient $patient, DentalPlan $plan): void
    {
        abort_unless($plan->patient_id === $patient->id, 404);
    }

    /** What the plan and procedure forms need. @return array<string, mixed> */
    private function formData(Patient $patient): array
    {
        return [
            'patient' => $patient,
            'doctors' => Doctor::active()->orderBy('name')->get(['id', 'name']),
            'services' => Service::active()->where('name', '!=', Service::CONSULTATION_NAME)->orderBy('category')->orderBy('name')->get(['id', 'name', 'category', 'default_price']),
            'priorities' => DentalPriority::cases(),
        ];
    }
}
