<?php

namespace App\Mail;

use App\Models\DemoRequest;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class DemoRequestReceived extends Mailable
{
    public function __construct(public DemoRequest $demo) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'New demo request: '.$this->demo->clinic_name,
            replyTo: [$this->demo->email],
        );
    }

    public function content(): Content
    {
        return new Content(text: 'mail.demo-request');
    }
}
