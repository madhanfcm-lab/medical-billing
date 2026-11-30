<?php

namespace App\Mail;

use App\Marketing\Site;
use App\Models\SiteEnquiry;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class SiteEnquiryReceived extends Mailable
{
    public function __construct(public SiteEnquiry $enquiry) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: '['.Site::name().'] '.$this->enquiry->typeLabel().': '.$this->enquiry->name, replyTo: [$this->enquiry->email]);
    }

    public function content(): Content
    {
        return new Content(text: 'mail.site-enquiry');
    }
}
