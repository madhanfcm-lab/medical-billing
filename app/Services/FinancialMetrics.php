<?php

namespace App\Services;

use App\Enums\InvoiceStatus;
use App\Enums\PaymentType;
use App\Models\Appointment;
use App\Models\EmiInstallment;
use App\Models\EmiPlan;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Payment;
use App\Models\Visit;
use App\Reports\ReportFilters;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * THE owner of every financial figure shown by the dashboard, the analytics reports and the main dashboard cards.
 * Nothing else may re-derive "collected", "billed" or "outstanding": call this. Every method returns INTEGER PAISE
 * (or counts); formatting is the caller's job. Branch and organization isolation come from the models' global scopes.
 *
 * Accounting basis (full text in docs/phase-3-analytics.md):
 *  - Collected  = payment receipts, by payment_date (cash basis). A receipt is counted once: EMI receipts are
 *                 payments of type "emi", invoice receipts of type "invoice"; invoice.paid_amount is never added on top.
 *  - Billed     = grand_total of non-cancelled invoices, by invoice_date (accrual basis).
 *  - Outstanding= what is still owed today: balances of non-cancelled invoices + balances of open stand-alone EMI plans.
 *
 * The ReportFilters used here: from/to (inclusive days), doctorId, mode (payments only).
 */
class FinancialMetrics
{
    // --- building blocks -------------------------------------------------------------------------------------

    /** Restrict a date column to the inclusive days of the filter. Half-open (< next day) so it is index-friendly and safe for date or datetime storage. */
    private function window(Builder $query, string $column, ReportFilters $f): Builder
    {
        return $query
            ->when($f->from, fn ($q) => $q->where($column, '>=', $f->from->toDateString()))
            ->when($f->to, fn ($q) => $q->where($column, '<', $f->to->copy()->addDay()->toDateString()));
    }

    /** Subquery of the invoices of one doctor (branch and organization scoped). */
    private function doctorInvoiceIds(int $doctorId): Builder
    {
        return Invoice::query()->select('invoices.id')->where('invoices.doctor_id', $doctorId);
    }

    public function payments(ReportFilters $f): Builder
    {
        return $this->window(Payment::query(), 'payments.payment_date', $f)
            ->when($f->mode, fn ($q) => $q->where('payments.mode', $f->mode))
            // Payments have no doctor of their own: a doctor's payments are the ones against that doctor's invoices.
            ->when($f->doctorId, fn ($q) => $q->whereIn('payments.invoice_id', $this->doctorInvoiceIds($f->doctorId)));
    }

    /** Non-cancelled invoices dated in the period. */
    public function invoices(ReportFilters $f): Builder
    {
        return $this->window(Invoice::query()->where('invoices.status', '!=', InvoiceStatus::Cancelled->value), 'invoices.invoice_date', $f)
            ->when($f->doctorId, fn ($q) => $q->where('invoices.doctor_id', $f->doctorId));
    }

    private function openPlans(?int $doctorId): Builder
    {
        return EmiPlan::query()->open()
            ->when($doctorId, fn ($q) => $q->whereIn('emi_plans.invoice_id', $this->doctorInvoiceIds($doctorId)));
    }

    private function paise(mixed $sum): int
    {
        return to_paise($sum ?? 0);
    }

    // --- collections (cash basis) ----------------------------------------------------------------------------

    public function collected(ReportFilters $f): int
    {
        return $this->paise($this->payments($f)->sum('payments.amount'));
    }

    public function receiptCount(ReportFilters $f): int
    {
        return $this->payments($f)->count();
    }

    /** @return list<array{mode: string, n: int, paise: int}> biggest first */
    public function collectedByMode(ReportFilters $f): array
    {
        return $this->payments($f)->selectRaw('payments.mode as mode, COUNT(*) as n, SUM(payments.amount) as total')->groupBy('payments.mode')->get()
            ->map(fn ($r) => ['mode' => $r->mode instanceof \BackedEnum ? $r->mode->value : (string) $r->mode, 'n' => (int) $r->n, 'paise' => $this->paise($r->total)])
            ->sortByDesc('paise')->values()->all();
    }

    /** @return array<string, array{n: int, paise: int}> keyed by PaymentType value (invoice | emi) */
    public function collectedByType(ReportFilters $f): array
    {
        $rows = $this->payments($f)->selectRaw('payments.type as type, COUNT(*) as n, SUM(payments.amount) as total')->groupBy('payments.type')->get();
        $out = [];
        foreach (PaymentType::cases() as $t) {
            $out[$t->value] = ['n' => 0, 'paise' => 0];
        }
        foreach ($rows as $r) {
            $type = $r->type instanceof \BackedEnum ? $r->type->value : (string) $r->type;
            $out[$type] = ['n' => (int) $r->n, 'paise' => $this->paise($r->total)];
        }

        return $out;
    }

    /** @return array<string, array<string, int>> mode value => [invoice => paise, emi => paise] */
    public function collectedByModeAndType(ReportFilters $f): array
    {
        $out = [];
        foreach ($this->payments($f)->selectRaw('payments.mode as mode, payments.type as type, SUM(payments.amount) as total')->groupBy('payments.mode', 'payments.type')->get() as $r) {
            $mode = $r->mode instanceof \BackedEnum ? $r->mode->value : (string) $r->mode;
            $type = $r->type instanceof \BackedEnum ? $r->type->value : (string) $r->type;
            $out[$mode][$type] = $this->paise($r->total);
        }

        return $out;
    }

    /** EMI receipts (instalments and down payments) in the period, counted once each. */
    public function emiCollected(ReportFilters $f): int
    {
        return $this->paise($this->payments($f)->where('payments.type', PaymentType::Emi->value)->sum('payments.amount'));
    }

    /** @return array<string, int> "Y-m-d" => paise, only days that have receipts */
    public function collectedByDay(ReportFilters $f): array
    {
        $out = [];
        foreach ($this->payments($f)->selectRaw('payments.payment_date as d, SUM(payments.amount) as total')->groupBy('payments.payment_date')->get() as $r) {
            $day = substr((string) $r->d, 0, 10);
            $out[$day] = ($out[$day] ?? 0) + $this->paise($r->total);
        }
        ksort($out);

        return $out;
    }

    /** @return array<int, array{n: int, paise: int}> keyed by branch id */
    public function collectedByBranch(ReportFilters $f): array
    {
        $out = [];
        foreach ($this->payments($f)->selectRaw('payments.branch_id as b, COUNT(*) as n, SUM(payments.amount) as total')->groupBy('payments.branch_id')->get() as $r) {
            $out[(int) $r->b] = ['n' => (int) $r->n, 'paise' => $this->paise($r->total)];
        }

        return $out;
    }

    // --- billing (accrual basis) -----------------------------------------------------------------------------

    /** @return array{n: int, billed: int, discount: int, paid: int, balance: int} */
    public function invoiceTotals(ReportFilters $f): array
    {
        $r = $this->invoices($f)->selectRaw('COUNT(*) as n, SUM(grand_total) as billed, SUM(discount_amount) as disc, SUM(paid_amount) as paid, SUM(balance_amount) as bal')->first();

        return ['n' => (int) $r->n, 'billed' => $this->paise($r->billed), 'discount' => $this->paise($r->disc), 'paid' => $this->paise($r->paid), 'balance' => $this->paise($r->bal)];
    }

    /** Discounts typed on invoice lines (already deducted from the billed amounts, unlike the bill-level discount). */
    public function lineDiscounts(ReportFilters $f): int
    {
        return $this->paise(InvoiceItem::query()->whereIn('invoice_id', $this->invoices($f)->select('invoices.id'))->sum('discount_amount'));
    }

    /** @return array<string, array{n: int, balance: int}> keyed by InvoiceStatus value (non-cancelled only) */
    public function invoiceStatusBreakdown(ReportFilters $f): array
    {
        $out = [];
        foreach ([InvoiceStatus::Unpaid, InvoiceStatus::PartiallyPaid, InvoiceStatus::Paid] as $s) {
            $out[$s->value] = ['n' => 0, 'balance' => 0];
        }
        foreach ($this->invoices($f)->selectRaw('invoices.status as status, COUNT(*) as n, SUM(balance_amount) as bal')->groupBy('invoices.status')->get() as $r) {
            $status = $r->status instanceof \BackedEnum ? $r->status->value : (string) $r->status;
            $out[$status] = ['n' => (int) $r->n, 'balance' => $this->paise($r->bal)];
        }

        return $out;
    }

    /**
     * Invoice cohort per doctor: billed, discount and what has been paid against those invoices so far.
     * Keyed by doctor id (0 = no doctor assigned). Values are DB sums (decimal strings), so callers can render them as they are.
     *
     * @return Collection<int, object{doctor_id: ?int, n: int, disc: mixed, billed: mixed, paid: mixed, bal: mixed}>
     */
    public function invoicesByDoctor(ReportFilters $f)
    {
        return $this->invoices($f)
            ->selectRaw('doctor_id, COUNT(*) as n, COALESCE(SUM(discount_amount),0) as disc, COALESCE(SUM(grand_total),0) as billed, COALESCE(SUM(paid_amount),0) as paid, COALESCE(SUM(balance_amount),0) as bal')
            ->groupBy('doctor_id')->get()->keyBy(fn ($r) => $r->doctor_id ?? 0);
    }

    /** @return array<int, array{n: int, billed: int, discount: int, paid: int, balance: int}> keyed by branch id */
    public function invoicesByBranch(ReportFilters $f): array
    {
        $out = [];
        foreach ($this->invoices($f)->selectRaw('invoices.branch_id as b, COUNT(*) as n, SUM(grand_total) as billed, SUM(discount_amount) as disc, SUM(paid_amount) as paid, SUM(balance_amount) as bal')->groupBy('invoices.branch_id')->get() as $r) {
            $out[(int) $r->b] = ['n' => (int) $r->n, 'billed' => $this->paise($r->billed), 'discount' => $this->paise($r->disc), 'paid' => $this->paise($r->paid), 'balance' => $this->paise($r->bal)];
        }

        return $out;
    }

    // --- outstanding (a snapshot of today) -------------------------------------------------------------------

    /**
     * What is owed right now: balances of non-cancelled invoices plus open stand-alone EMI plans
     * (a plan tied to an invoice is already inside that invoice's balance). With a doctor filter only that doctor's
     * invoices count: stand-alone plans have no doctor.
     *
     * @return array{invoices: int, emi: int, total: int}
     */
    public function outstanding(?int $doctorId = null): array
    {
        $invoices = $this->paise(Invoice::query()->where('status', '!=', InvoiceStatus::Cancelled->value)
            ->when($doctorId, fn ($q) => $q->where('doctor_id', $doctorId))->sum('balance_amount'));
        $emi = $doctorId ? 0 : $this->paise(EmiPlan::query()->open()->whereNull('invoice_id')->sum('balance_amount'));

        return ['invoices' => $invoices, 'emi' => $emi, 'total' => $invoices + $emi];
    }

    /**
     * Balance of every open EMI plan (invoice-linked plans included). This is a SUBSET view of outstanding:
     * the invoice-linked part is already inside the invoice balances, so never add it to outstanding().
     */
    public function emiOutstanding(?int $doctorId = null): int
    {
        return $this->paise($this->openPlans($doctorId)->sum('balance_amount'));
    }

    /**
     * Overdue = EMI instalments past their due date and unpaid, on open plans (invoices carry no due date, so
     * an unpaid invoice is "outstanding", never "overdue"). Same rule as the "Overdue EMI instalments" dashboard card.
     *
     * @return array{n: int, paise: int}
     */
    public function overdueEmi(?int $doctorId = null): array
    {
        $r = EmiInstallment::query()->overdue()
            ->when($doctorId, fn ($q) => $q->whereIn('emi_installments.emi_plan_id', $this->openPlans($doctorId)->select('emi_plans.id')))
            ->selectRaw('COUNT(*) as n, COALESCE(SUM(emi_installments.amount - emi_installments.paid_amount),0) as due')->first();

        return ['n' => (int) $r->n, 'paise' => $this->paise($r->due)];
    }

    // --- patients and appointments (activity, not money) -----------------------------------------------------

    /**
     * Distinct patients seen in the period. "New" = no earlier visit in this branch scope before the period started.
     *
     * @return array{new: int, returning: int}
     */
    public function newVsReturning(ReportFilters $f): array
    {
        $visits = fn (): Builder => $this->window(Visit::query(), 'visits.visit_date', $f)->when($f->doctorId, fn ($q) => $q->where('visits.doctor_id', $f->doctorId));
        $total = $visits()->distinct()->count('visits.patient_id');
        $new = $f->from
            ? $visits()->whereNotIn('visits.patient_id', Visit::query()->select('visits.patient_id')->where('visits.visit_date', '<', $f->from->toDateString()))->distinct()->count('visits.patient_id')
            : $total;

        return ['new' => $new, 'returning' => $total - $new];
    }

    /** @return array<string, int> AppointmentStatus value => count, by appointment date */
    public function appointmentsByStatus(ReportFilters $f): array
    {
        return $this->window(Appointment::query(), 'appointments.appointment_date', $f)
            ->when($f->doctorId, fn ($q) => $q->where('appointments.doctor_id', $f->doctorId))
            ->selectRaw('appointments.status as status, COUNT(*) as n')->groupBy('appointments.status')->get()
            ->mapWithKeys(fn ($r) => [($r->status instanceof \BackedEnum ? $r->status->value : (string) $r->status) => (int) $r->n])->all();
    }
}
