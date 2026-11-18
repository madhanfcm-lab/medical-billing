<?php

namespace App\Services;

use App\Mail\SubscriptionPaymentReceived;
use App\Models\Organization;
use App\Models\OrganizationPayment;
use App\Models\PlatformActivity;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/** What customers have paid the platform owner, and how far that pays for. */
class SubscriptionService
{
    /**
     * Record a payment (cash, UPI, bank, cheque or online) and move "paid until" forward by the months covered. A customer
     * still covered is extended from the day their cover ends (nothing is lost by paying early); one that has lapsed starts
     * again from the day of payment. Every payment gets an invoice number. The same gateway payment is never counted twice.
     */
    public function recordPayment(Organization $org, string $amount, Carbon $paidOn, string $mode, int $months, ?string $reference = null, ?string $notes = null, string $source = 'manual', ?string $gatewayPaymentId = null): OrganizationPayment
    {
        $payment = DB::transaction(function () use ($org, $amount, $paidOn, $mode, $months, $reference, $notes, $source, $gatewayPaymentId) {
            if ($gatewayPaymentId && ($existing = OrganizationPayment::where('gateway_payment_id', $gatewayPaymentId)->first())) {
                return $existing->setAttribute('already_recorded', true);
            }

            $locked = Organization::query()->whereKey($org->id)->lockForUpdate()->firstOrFail();
            $cover = $locked->coveredUntil();
            $stillCovered = $cover && $cover->gte(today());
            $base = $stillCovered ? $cover->copy() : today();
            $newUntil = $base->copy()->addMonthsNoOverflow($months);

            $payment = OrganizationPayment::create([
                'organization_id' => $locked->id, 'amount' => $amount, 'paid_on' => $paidOn->toDateString(), 'mode' => $mode,
                'reference' => $reference, 'months' => $months, 'previous_paid_until' => $locked->paid_until?->toDateString(),
                'covers_from' => ($stillCovered ? $base->copy()->addDay() : $base)->toDateString(), 'new_paid_until' => $newUntil->toDateString(),
                'notes' => $notes, 'recorded_by' => auth()->id(), 'source' => $source, 'gateway_payment_id' => $gatewayPaymentId,
                'gst_percent' => (float) config('clinic.platform.gst_percent'),
                'invoice_number' => $this->nextInvoiceNumber(),
            ]);
            $locked->update(['paid_until' => $newUntil->toDateString()]);

            PlatformActivity::record('payment', "Payment of ₹{$amount} ({$payment->mode_label}) recorded for {$locked->name}: {$months} month(s), paid until ".format_date($newUntil), $locked,
                ['paid_until' => $payment->previous_paid_until?->toDateString()], ['paid_until' => $newUntil->toDateString(), 'amount' => $amount, 'invoice' => $payment->invoice_number]);

            return $payment;
        });

        if (! $payment->getAttribute('already_recorded')) {
            $this->emailReceipt($payment);
        }

        return $payment;
    }

    /** Take back the most recent payment (a mistake): the cover goes back to what it was. Older ones cannot be undone out of order. */
    public function undoPayment(OrganizationPayment $payment): void
    {
        DB::transaction(function () use ($payment) {
            $org = Organization::query()->whereKey($payment->organization_id)->lockForUpdate()->firstOrFail();

            if ((int) $org->payments()->reorder()->max('id') !== $payment->id) {
                throw ValidationException::withMessages(['payment' => __('Only the most recent payment can be undone.')]);
            }

            $org->update(['paid_until' => $payment->previous_paid_until?->toDateString()]);
            PlatformActivity::record('payment_undone', "Payment of ₹{$payment->amount} (invoice {$payment->invoice_number}) for {$org->name} was undone", $org,
                ['paid_until' => $payment->new_paid_until->toDateString()], ['paid_until' => $payment->previous_paid_until?->toDateString()]);
            $payment->delete();
        });
    }

    /** SUB-2026-00001, one series for the whole platform, never repeated and never skipped. */
    public function nextInvoiceNumber(): string
    {
        $year = now()->year;
        // lock first, create only if missing (see NumberGenerator: creating before locking deadlocks on MySQL)
        $find = fn () => DB::table('platform_sequences')->where('type', 'subscription')->where('year', $year)->lockForUpdate()->first();
        $row = $find();
        if ($row === null) {
            DB::table('platform_sequences')->insertOrIgnore(['type' => 'subscription', 'year' => $year, 'last_number' => 0]);
            $row = $find();
        }
        DB::table('platform_sequences')->where('type', 'subscription')->where('year', $year)->update(['last_number' => $row->last_number + 1]);

        return sprintf('SUB-%d-%05d', $year, $row->last_number + 1);
    }

    /** The invoice goes to the clinic's admin by e-mail. A mail problem must never undo a payment. */
    private function emailReceipt(OrganizationPayment $payment): void
    {
        try {
            $admin = app(OrganizationService::class)->owner($payment->organization);
            if ($admin?->email) {
                Mail::to($admin->email)->send(new SubscriptionPaymentReceived($payment));
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
