<?php

namespace App\Mail;

use App\Models\OrganizationPayment;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** "We received your payment" with the invoice attached. */
class SubscriptionPaymentReceived extends Mailable
{
    public function __construct(public readonly OrganizationPayment $payment) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Payment received: invoice {$this->payment->invoice_number}");
    }

    public function content(): Content
    {
        return new Content(view: 'mail.subscription-payment', with: ['payment' => $this->payment, 'org' => $this->payment->organization, 'platform' => config('clinic.platform')]);
    }

    /** @return list<Attachment> */
    public function attachments(): array
    {
        $pdf = Pdf::loadView('subscription.invoice', ['payment' => $this->payment, 'pdf' => true, 'pdfUrl' => ''])->setPaper('a4')->output();

        return [Attachment::fromData(fn () => $pdf, "{$this->payment->invoice_number}.pdf")->withMime('application/pdf')];
    }
}
