<?php

namespace App\Http\Controllers\Consultations;

use App\Http\Controllers\Controller;
use App\Http\Requests\Consultations\SaveConsultationRequest;
use App\Models\TherapyPlan;
use App\Models\Visit;
use App\Models\VisitConsultation;
use App\Services\Consultation\ConsultationService;
use App\Services\Consultation\ConsultationTemplate;
use App\Services\Consultation\TherapyService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * The consultation of one visit for one specialty (the {specialty} segment of the URL). The specialty must be enabled for the clinic and
 * have a template, otherwise the URL does not exist (404). Thin: the rules are in ConsultationService and the template validator.
 */
class ConsultationController extends Controller
{
    public function __construct(private readonly ConsultationService $consultations) {}

    public function show(Visit $visit, string $specialty): View
    {
        $template = $this->template($specialty);
        $consultation = $this->consultation($visit, $template);
        $this->authorize('view', $consultation);

        $user = auth()->user();
        $canManage = $user->can('manage', $consultation);
        $editable = $canManage && ! $consultation->isFinal();
        abort_if(! $consultation->exists && ! $canManage, 404);   // nothing to read yet and nothing this person may start

        $data = [
            'visit' => $visit->loadMissing(['patient', 'doctor']), 'template' => $template, 'consultation' => $consultation,
            'editable' => $editable, 'canManage' => $canManage, 'canReopen' => $consultation->exists && $user->can('reopen', $consultation),
            'prescriptions' => $template->showsPrescriptions() ? $this->consultations->prescriptions($visit) : collect(),
            'plans' => collect(), 'modalities' => [],
        ];
        if ($template->specialty->value === 'physiotherapy') {
            $data['plans'] = TherapyPlan::query()->where('patient_id', $visit->patient_id)->withCount('sessions')->latest('id')->get();
            $data['modalities'] = app(TherapyService::class)->modalities();
        }

        return view('consultations.show', $data);
    }

    public function save(SaveConsultationRequest $request, Visit $visit, string $specialty): RedirectResponse
    {
        $result = $this->consultations->save($visit, $request->template(), $request->consultationData(), $request->isFinal(), $request->user());

        $message = $request->isFinal() ? __('Consultation finalized.') : __('Draft saved.');
        $flash = ['success' => $message];
        if ($result['follow_up'] === 'created') {
            $flash['success'] .= ' '.__('A follow-up was created.');
        } elseif ($result['follow_up'] === 'updated') {
            $flash['success'] .= ' '.__('The follow-up date was updated.');
        } elseif ($result['follow_up'] === 'skipped') {
            $flash['warning'] = __('No follow-up was created: you are not allowed to manage follow-ups.');
        }

        return redirect()->route('consultations.show', [$visit, $specialty])->with($flash);
    }

    public function reopen(Visit $visit, string $specialty): RedirectResponse
    {
        $template = $this->template($specialty);
        $consultation = $this->consultation($visit, $template);
        abort_unless($consultation->exists, 404);
        $this->authorize('reopen', $consultation);
        $this->consultations->reopen($consultation);

        return redirect()->route('consultations.show', [$visit, $specialty])->with('success', __('Consultation reopened as a draft.'));
    }

    /** A clean printable page (browser print / save as PDF). */
    public function print(Visit $visit, string $specialty): View
    {
        return view('consultations.document', $this->document($visit, $specialty, false, false));
    }

    public function pdf(Visit $visit, string $specialty): Response
    {
        $data = $this->document($visit, $specialty, true, false);

        return Pdf::loadView('consultations.document', $data)->setPaper('a4')->download('consultation-'.$visit->id.'-'.$specialty.'.pdf');
    }

    /** The spectacle prescription of an eye consultation, as its own printable page. */
    public function spectacle(Visit $visit, string $specialty): View
    {
        return view('consultations.document', $this->document($visit, $specialty, false, true));
    }

    /** @return array<string, mixed> */
    private function document(Visit $visit, string $specialty, bool $pdf, bool $spectacle): array
    {
        $template = $this->template($specialty);
        abort_if($spectacle && ! $template->extra('spectacle'), 404);
        $consultation = $this->consultation($visit, $template);
        abort_unless($consultation->exists, 404);
        $this->authorize('view', $consultation);

        return [
            'visit' => $visit->loadMissing(['patient', 'doctor.department', 'branch']), 'patient' => $visit->patient, 'template' => $template,
            'consultation' => $consultation, 'pdf' => $pdf, 'spectacle' => $spectacle,
            'prescriptions' => $template->showsPrescriptions() ? $this->consultations->prescriptions($visit)->load('items') : collect(),
        ];
    }

    private function template(string $specialty): ConsultationTemplate
    {
        return $this->consultations->templateFor($specialty) ?? abort(404);
    }

    /** The saved consultation, or a fresh unsaved one bound to the visit (so the policy can answer "may this person start one?"). */
    private function consultation(Visit $visit, ConsultationTemplate $template): VisitConsultation
    {
        return VisitConsultation::query()->where('visit_id', $visit->id)->where('specialty', $template->specialty->value)->first()
            ?? (new VisitConsultation(['specialty' => $template->specialty->value]))->belongToVisit($visit);
    }
}
