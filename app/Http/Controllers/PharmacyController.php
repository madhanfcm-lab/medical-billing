<?php

namespace App\Http\Controllers;

use App\Enums\PaymentMode;
use App\Http\Requests\Pharmacy\BillDispensingRequest;
use App\Http\Requests\Pharmacy\DispenseRequest;
use App\Models\Dispensing;
use App\Models\PatientPrescription;
use App\Services\PharmacyService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** Pharmacy dispensing and medicine billing: separate from writing prescriptions, and from each other. */
class PharmacyController extends Controller
{
    public function __construct(private readonly PharmacyService $pharmacy) {}

    /** Finalized prescriptions of the current branch with what is still to hand over. */
    public function index(Request $request): View
    {
        $term = trim((string) $request->query('q'));
        $show = $request->query('show', 'pending');
        $query = PatientPrescription::query()->where('status', PatientPrescription::FINAL)->with(['patient:id,uhid,name', 'doctor:id,name', 'items'])->latest('finalized_at');
        if ($term !== '') {
            $query->whereHas('patient', fn ($p) => $p->search($term));
        }
        $rows = $query->paginate(20)->withQueryString();
        $rows->getCollection()->transform(function (PatientPrescription $rx) {
            $states = $rx->items->map(fn ($i) => $this->pharmacy->lineState($i));
            $rx->setAttribute('pharmacy_remaining', $states->sum('remaining'));
            $rx->setAttribute('pharmacy_dispensed', $states->sum('dispensed'));
            $rx->setAttribute('pharmacy_dispensable', $states->whereNull('blocked')->count());

            return $rx;
        });
        if ($show === 'pending') {
            $rows->setCollection($rows->getCollection()->filter(fn ($r) => $r->pharmacy_remaining > 0)->values());
        }

        return view('pharmacy.index', ['rows' => $rows, 'q' => $term, 'show' => $show]);
    }

    public function show(Request $request, PatientPrescription $prescription): View
    {
        $prescription->load(['patient', 'doctor', 'items']);

        return view('pharmacy.show', [
            'rx' => $prescription,
            'states' => $prescription->items->map(fn ($i) => $this->pharmacy->lineState($i)),
            'dispensings' => $prescription->dispensings()->with(['lines.batches', 'user', 'invoice'])->latest('id')->get(),
            'key' => (string) Str::uuid(),
            'modes' => PaymentMode::options(),
        ]);
    }

    public function dispense(DispenseRequest $request, PatientPrescription $prescription): RedirectResponse
    {
        $dispensing = $this->pharmacy->dispense($prescription, $request->validated('lines'), $request->validated('idempotency_key'), $request->validated('notes'));

        return redirect()->route('pharmacy.show', $prescription)->with('success', $dispensing->replayed
            ? __('This dispensing was already recorded. Nothing was done twice.')
            : __('Dispensed. Stock has been reduced. Bill it when you are ready.'));
    }

    public function bill(BillDispensingRequest $request, Dispensing $dispensing): RedirectResponse
    {
        $invoice = $this->pharmacy->bill($dispensing, $request->validated());

        return redirect()->route('pharmacy.show', $dispensing->prescription_id)->with('success', __('Medicines billed on invoice :v1.', ['v1' => $invoice->invoice_number]));
    }
}
