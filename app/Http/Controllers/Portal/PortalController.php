<?php

namespace App\Http\Controllers\Portal;

use App\Enums\AppointmentStatus;
use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\FollowUp;
use App\Models\Invoice;
use App\Models\Patient;
use App\Models\Payment;
use App\Models\Visit;
use App\Services\WebsiteContent;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * What a patient sees of their own record: visits and treatment, bills and payments, what is coming up. Everything is looked
 * up by the signed-in patient's id and nothing else, so a patient can never reach anyone else's record (a wrong id is a 404).
 * Staff notes and other patients' details are never shown.
 */
class PortalController extends Controller
{
    private function patient(): Patient
    {
        return Auth::guard('patient')->user()->patient;
    }

    /** The patient's own clinic's branding: a signed-in patient is always shown their own clinic, whatever address they came in on. */
    private function site(): WebsiteContent
    {
        return new WebsiteContent($this->patient()->organization_id);
    }

    /** @template T of \Illuminate\Database\Eloquent\Model @param class-string<T> $model */
    private function mine(string $model)
    {
        return $model::query()->withoutGlobalScope('organization')->withoutGlobalScope('branch')->where('patient_id', $this->patient()->id);
    }

    public function home(): View
    {
        $p = $this->patient();
        $bills = $this->mine(Invoice::class)->where('status', '!=', 'cancelled');

        return view('portal.home', [
            'site' => $this->site(), 'patient' => $p,
            'balance' => from_paise((clone $bills)->get(['balance_amount'])->sum(fn ($i) => to_paise($i->balance_amount))),
            'upcoming' => $this->mine(Appointment::class)->with('doctor:id,name')->whereDate('appointment_date', '>=', today())->whereIn('status', [AppointmentStatus::Scheduled->value, AppointmentStatus::Confirmed->value])->orderBy('appointment_date')->orderBy('appointment_time')->limit(5)->get(),
            'followUps' => $this->mine(FollowUp::class)->whereDate('follow_up_date', '>=', today())->where('status', 'scheduled')->orderBy('follow_up_date')->limit(5)->get(),
            'visits' => $this->mine(Visit::class)->with('doctor:id,name')->latest('visit_date')->latest('id')->limit(3)->get(),
            'invoices' => $this->mine(Invoice::class)->latest('invoice_date')->latest('id')->limit(3)->get(),
        ]);
    }

    public function visits(): View
    {
        return view('portal.visits', ['site' => $this->site(), 'patient' => $this->patient(), 'visits' => $this->mine(Visit::class)->with('doctor:id,name')->latest('visit_date')->latest('id')->paginate(15)]);
    }

    public function visit(int $id): View
    {
        $visit = $this->mine(Visit::class)->with('doctor:id,name')->findOrFail($id);

        return view('portal.visit', ['site' => $this->site(), 'patient' => $this->patient(), 'visit' => $visit,
            'invoices' => $this->mine(Invoice::class)->where('visit_id', $visit->id)->get()]);
    }

    public function bills(): View
    {
        $paid = $this->mine(Payment::class)->with('invoice:id,invoice_number')->latest('payment_date')->latest('id')->limit(10)->get();

        return view('portal.bills', ['site' => $this->site(), 'patient' => $this->patient(), 'invoices' => $this->mine(Invoice::class)->with('doctor:id,name')->latest('invoice_date')->latest('id')->paginate(15), 'payments' => $paid]);
    }

    public function bill(int $id): View
    {
        $invoice = $this->mine(Invoice::class)->with(['items', 'doctor:id,name'])->findOrFail($id);

        return view('portal.bill', ['site' => $this->site(), 'patient' => $this->patient(), 'invoice' => $invoice,
            'payments' => $this->mine(Payment::class)->where('invoice_id', $invoice->id)->orderBy('payment_date')->orderBy('id')->get()]);
    }
}
