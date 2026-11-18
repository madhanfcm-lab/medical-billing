<?php

namespace App\Services;

use App\Mail\DemoRequestReceived;
use App\Models\DemoRequest;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/** Stores a demo request from the website and tells the configured address. The request is saved first: a mail error never loses it. */
class DemoRequestService
{
    /** @param array<string, mixed> $data */
    public function submit(array $data): DemoRequest
    {
        $demo = DemoRequest::create([
            'name' => $data['name'],
            'clinic_name' => $data['clinic_name'],
            'email' => $data['email'],
            'phone' => $data['phone'] ?? null,
            'specialty' => $data['specialty'] ?? null,
            'branches' => $data['branches'] ?? null,
            'message' => $data['message'] ?? null,
        ]);

        $to = trim((string) config('product.demo_email'));
        if ($to !== '') {
            try {
                Mail::to($to)->send(new DemoRequestReceived($demo));
                $demo->forceFill(['notified_at' => now()])->save();
            } catch (Throwable $e) {
                Log::warning('Demo request notification could not be sent', ['demo_request_id' => $demo->id, 'error' => $e->getMessage()]);
            }
        }

        return $demo;
    }
}
