<?php

namespace App\Services;

use App\Mail\SiteEnquiryReceived;
use App\Marketing\Site;
use App\Models\SiteEnquiry;
use App\Models\SiteEnquiryEvent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Saves what a visitor sent through the website, and manages it afterwards. The enquiry is saved first: a mail error never
 * loses it. The same submission sent twice (double click, refresh) is saved once.
 */
class SiteEnquiryService
{
    /** A repeat of the same submission within this many hours is the same enquiry. */
    private const DUPLICATE_HOURS = 24;

    /** @param array<string, mixed> $data @return array{enquiry: SiteEnquiry, duplicate: bool} */
    public function submit(string $type, array $data, string $source): array
    {
        abort_unless(isset(SiteEnquiry::TYPES[$type]), 500);

        $fingerprint = sha1(implode('|', [$type, mb_strtolower(trim((string) $data['email'])), preg_replace('/\s+/', ' ', mb_strtolower(trim((string) ($data['message'] ?? '')))), $data['product'] ?? '', $data['plan'] ?? '', $data['subject'] ?? '']));

        $existing = SiteEnquiry::query()->where('fingerprint', $fingerprint)->where('created_at', '>=', now()->subHours(self::DUPLICATE_HOURS))->first();
        if ($existing) {
            return ['enquiry' => $existing, 'duplicate' => true];
        }

        $enquiry = DB::transaction(function () use ($type, $data, $source, $fingerprint) {
            $e = SiteEnquiry::create([
                'type' => $type, 'status' => 'new', 'fingerprint' => $fingerprint, 'source' => $source,
                'name' => trim((string) $data['name']), 'email' => mb_strtolower(trim((string) $data['email'])),
                'phone' => $data['phone'] ?? null, 'organization' => $data['organization'] ?? null, 'subject' => $data['subject'] ?? null,
                'message' => $data['message'] ?? null, 'product' => $data['product'] ?? null, 'plan' => $data['plan'] ?? null, 'branches' => $data['branches'] ?? null,
                'clinic_type' => $data['clinic_type'] ?? null, 'doctors' => $data['doctors'] ?? null,
            ]);
            $e->events()->create(['kind' => 'created', 'to_status' => 'new', 'note' => 'Received from the website ('.$source.').', 'created_at' => now()]);

            return $e;
        });

        $to = Site::get('contact.notify_email') ?: (string) config('product.demo_email');
        if ($to !== '') {
            try {
                Mail::to($to)->send(new SiteEnquiryReceived($enquiry));
                $enquiry->forceFill(['notified_at' => now()])->save();
            } catch (Throwable $e) {
                Log::warning('Enquiry notification could not be sent', ['enquiry_id' => $enquiry->id, 'error' => $e->getMessage()]);
            }
        }

        return ['enquiry' => $enquiry, 'duplicate' => false];
    }

    public function changeStatus(SiteEnquiry $enquiry, string $status, ?int $userId, ?string $note = null): void
    {
        abort_unless(isset(SiteEnquiry::STATUSES[$status]), 422);
        if ($enquiry->status === $status) {
            return;
        }
        $from = $enquiry->status;
        DB::transaction(function () use ($enquiry, $status, $from, $userId, $note) {
            $enquiry->forceFill(['status' => $status])->save();
            SiteEnquiryEvent::create(['enquiry_id' => $enquiry->id, 'user_id' => $userId, 'kind' => 'status', 'from_status' => $from, 'to_status' => $status, 'note' => $note, 'created_at' => now()]);
        });
    }

    public function addNote(SiteEnquiry $enquiry, string $note, ?int $userId): void
    {
        SiteEnquiryEvent::create(['enquiry_id' => $enquiry->id, 'user_id' => $userId, 'kind' => 'note', 'note' => $note, 'created_at' => now()]);
        $enquiry->touch();
    }

    public function setFollowUp(SiteEnquiry $enquiry, ?string $date, ?int $userId): void
    {
        $enquiry->forceFill(['follow_up_on' => $date ?: null])->save();
        SiteEnquiryEvent::create(['enquiry_id' => $enquiry->id, 'user_id' => $userId, 'kind' => 'follow_up', 'note' => $date ? 'Follow-up set for '.$date.'.' : 'Follow-up cleared.', 'created_at' => now()]);
    }
}
