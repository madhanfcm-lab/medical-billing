<?php

namespace App\Http\Controllers;

use App\Enums\InvestigationCategory;
use App\Enums\InvestigationStatus;
use App\Enums\PaymentMode;
use App\Http\Requests\Investigations\BillInvestigationsRequest;
use App\Http\Requests\Investigations\RecordResultRequest;
use App\Http\Requests\Investigations\RequestInvestigationsRequest;
use App\Models\Doctor;
use App\Models\Investigation;
use App\Models\InvestigationItem;
use App\Models\InvestigationRequest;
use App\Models\Patient;
use App\Models\PatientDocument;
use App\Models\Visit;
use App\Services\InvestigationService;
use App\Services\PatientRecordService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Investigation requests, results and billing. Patient-level routes always check that the person may see that patient. */
class InvestigationController extends Controller
{
    public function __construct(private readonly InvestigationService $service, private readonly PatientRecordService $records) {}

    /** The work list: tests of this branch (still to do by default), for staff who record results. Doctors see only their own patients. */
    public function index(Request $request): View
    {
        $user = $request->user();
        $status = (string) $request->query('status', 'open');
        $query = InvestigationItem::query()->with(['request.patient:id,uhid,name', 'request.doctor'])
            ->whereHas('request', fn ($q) => $q->whereIn('patient_id', Patient::query()->visibleTo($user)->select('id')))->latest('id');
        if ($status === 'open') {
            $query->whereIn('status', [InvestigationStatus::Requested->value, InvestigationStatus::InProgress->value]);
        } elseif (InvestigationStatus::tryFrom($status)) {
            $query->where('status', $status);
        }
        if (InvestigationCategory::tryFrom((string) $request->query('category'))) {
            $query->where('category', $request->query('category'));
        }
        if (($term = trim((string) $request->query('q'))) !== '') {
            $query->whereHas('request.patient', fn ($p) => $p->search($term));
        }

        return view('investigations.queue', [
            'items' => $query->paginate(25)->withQueryString(), 'status' => $status, 'q' => $term, 'category' => (string) $request->query('category'),
            'categories' => InvestigationCategory::options(), 'statuses' => InvestigationStatus::cases(),
        ]);
    }

    /** One patient's investigation history, with result entry and billing. */
    public function patient(Request $request, Patient $patient): View
    {
        $this->authorize('viewInvestigations', $patient);
        $user = $request->user();

        return view('investigations.patient', [
            'patient' => $patient,
            'requests' => InvestigationRequest::query()->where('patient_id', $patient->id)->with(['items.documents', 'items.invoiceItem.invoice', 'items.resultedBy', 'doctor'])
                ->latest('requested_on')->latest('id')->get(),
            'canRequest' => $user->can('requestInvestigations', $patient), 'canResult' => $user->can('resultInvestigations', $patient), 'canBill' => $user->can('billInvestigations', $patient),
            'modes' => PaymentMode::options(), 'flags' => InvestigationItem::FLAGS,
        ]);
    }

    public function create(Request $request, Patient $patient): View
    {
        $this->authorize('requestInvestigations', $patient);

        return view('investigations.create', [
            'patient' => $patient,
            'catalogue' => Investigation::query()->active()->with('service')->orderBy('name')->get()->groupBy(fn ($i) => $i->category->value),
            'categories' => InvestigationCategory::options(),
            'visits' => Visit::query()->where('patient_id', $patient->id)->latest('visit_date')->limit(10)->get(['id', 'visit_date']),
            'doctors' => $request->user()->hasRole('doctor') ? collect() : Doctor::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(RequestInvestigationsRequest $request, Patient $patient): RedirectResponse
    {
        $this->service->request($patient, $request->validated() + ['tests' => $request->tests()]);

        return redirect()->route('investigations.patient', $patient)->with('success', __('Investigations requested. Nothing has been billed yet.'));
    }

    public function start(Request $request, Patient $patient, int $item): RedirectResponse
    {
        $this->authorize('resultInvestigations', $patient);
        $this->service->start($this->item($patient, $item));

        return back()->with('success', __('Marked as in progress.'));
    }

    public function result(RecordResultRequest $request, Patient $patient, int $item): RedirectResponse
    {
        $this->service->recordResult($this->item($patient, $item), $request->validated(), $request->file('file'));

        return back()->with('success', __('Result saved.'));
    }

    public function cancel(Request $request, Patient $patient, int $item): RedirectResponse
    {
        $this->authorize('requestInvestigations', $patient);
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:255']], ['reason.required' => __('Say why the test is being cancelled.')]);
        $this->service->cancel($this->item($patient, $item), $data['reason']);

        return back()->with('success', __('Test cancelled.'));
    }

    public function bill(BillInvestigationsRequest $request, Patient $patient): RedirectResponse
    {
        $invoice = $this->service->bill($patient, array_map('intval', $request->validated('items')), $request->safe()->only(['pay_amount', 'pay_mode', 'pay_reference']));

        return redirect()->route('investigations.patient', $patient)->with('success', __('Billed on invoice :v1.', ['v1' => $invoice->invoice_number]));
    }

    /** A result file leaves the private disk only here: signed-in, may see the patient, file belongs to that test, and the access is logged. */
    public function file(Request $request, Patient $patient, int $item, int $document): Response
    {
        $this->authorize('viewInvestigations', $patient);
        $test = $this->item($patient, $item);
        $doc = PatientDocument::query()->where('patient_id', $patient->id)->where('investigation_item_id', $test->id)->findOrFail($document);

        $disk = Storage::disk(config('records.disk'));
        abort_unless($disk->exists($doc->path), 404);
        $download = $request->boolean('download');
        $this->records->logAccess($doc, $download);

        return $disk->response($doc->path, $doc->original_name, ['Content-Type' => $doc->mime, 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store'], $download ? 'attachment' : 'inline');
    }

    /** A test id from the URL must belong to this patient (and so to this clinic and branch, through its request). */
    private function item(Patient $patient, int $id): InvestigationItem
    {
        return InvestigationItem::query()->whereHas('request', fn ($q) => $q->where('patient_id', $patient->id))->findOrFail($id);
    }
}
