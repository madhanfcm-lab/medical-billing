<?php

namespace App\Http\Controllers;

use App\Enums\DentalAttachmentKind;
use App\Enums\DentalCondition;
use App\Enums\DentalNoteType;
use App\Enums\DentalStatus;
use App\Http\Requests\Dental\RecordFindingRequest;
use App\Http\Requests\Dental\StoreNoteRequest;
use App\Http\Requests\Dental\VoidFindingRequest;
use App\Models\DentalAttachment;
use App\Models\DentalFinding;
use App\Models\DentalNote;
use App\Models\DentalPlan;
use App\Models\DentalPlanItem;
use App\Models\Doctor;
use App\Models\Patient;
use App\Services\DentalChartService;
use App\Services\DentalNoteService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/** The patient's dental page: tooth chart, plans, notes and files. */
class DentalChartController extends Controller
{
    public function __construct(private readonly DentalChartService $chart, private readonly DentalNoteService $notes) {}

    public function show(Patient $patient): View
    {
        $this->authorize('open', [DentalPlan::class, $patient]);
        $user = request()->user();
        $chart = $this->chart->chart($patient);

        $plans = DentalPlan::query()->where('patient_id', $patient->id)->with(['doctor:id,name', 'items.service:id,name', 'items.doctor:id,name', 'items.invoice:id,invoice_number,status'])
            ->latest('id')->get();
        $plans->each(fn (DentalPlan $p) => $p->items->each->setRelation('plan', $p));   // no extra queries for the "ready to bill" list
        $billable = $plans->flatMap->items->filter(fn (DentalPlanItem $i) => $i->isBillable())->values();

        return view('dental.show', [
            'patient' => $patient,
            'chart' => $chart,
            'summary' => $this->chart->summary($chart),
            'conditions' => DentalCondition::cases(),
            'plans' => $plans,
            'billable' => $billable,
            'notes' => DentalNote::query()->where('patient_id', $patient->id)->with(['doctor:id,name', 'plan:id,title'])->latest('noted_on')->latest('id')->limit(100)->get(),
            'noteTypes' => DentalNoteType::cases(),
            'attachments' => $user->can('files', [DentalPlan::class, $patient])
                ? DentalAttachment::query()->where('patient_id', $patient->id)->with('creator:id,name')->latest('taken_on')->latest('id')->get()
                : null,
            'kinds' => DentalAttachmentKind::cases(),
            'doctors' => Doctor::active()->orderBy('name')->get(['id', 'name']),
            'visits' => $patient->visits()->with('doctor:id,name')->latest('visit_date')->latest('id')->limit(20)->get(),
            'canManage' => $user->can('manage', [DentalPlan::class, $patient]),
            'canBill' => $user->can('bill', [DentalPlan::class, $patient]),
            'canFiles' => $user->can('files', [DentalPlan::class, $patient]),
            'showPrimary' => ($patient->date_of_birth && $patient->date_of_birth->diffInYears(now(), true) < 13)
                || collect($chart)->contains(fn ($t) => $t['primary'] && ($t['condition'] !== null || $t['planned'] > 0 || $t['done'] > 0)),
            'statuses' => DentalStatus::cases(),
        ]);
    }

    public function storeFinding(RecordFindingRequest $request, Patient $patient): RedirectResponse
    {
        $finding = $this->chart->record($patient, $request->validated());

        return redirect()->route('dental.show', [$patient, 'tooth' => $finding->tooth])->with('success', 'Recorded on tooth '.$finding->tooth.': '.$finding->condition->label().'.');
    }

    public function voidFinding(VoidFindingRequest $request, Patient $patient, DentalFinding $finding): RedirectResponse
    {
        abort_unless($finding->patient_id === $patient->id, 404);
        $this->chart->void($finding, $request->validated('reason'));

        return redirect()->route('dental.show', [$patient, 'tooth' => $finding->tooth])->with('success', __('The entry was voided. It stays in the history.'));
    }

    public function storeNote(StoreNoteRequest $request, Patient $patient): RedirectResponse
    {
        $this->notes->add($patient, $request->validated());

        return redirect()->to(route('dental.show', $patient).'#notes')->with('success', __('Note saved.'));
    }
}
