<?php

namespace App\Services;

use App\Models\DentalAttachment;
use App\Models\Patient;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Clinical files live on the private ("local") disk under a random name and are only ever served by an authorized controller. */
class DentalAttachmentService
{
    public const DISK = 'local';

    public const MAX_KB = 10240;

    /** Allowed content types and the extension we store them under (never the client's name). */
    public const TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'application/pdf' => 'pdf'];

    /** @param  array<string, mixed>  $data */
    public function store(Patient $patient, array $data, ?UploadedFile $file): DentalAttachment
    {
        $path = $mime = $name = $size = null;
        if ($file) {
            $mime = (string) $file->getMimeType();   // sniffed from the content, not the client's claim
            $ext = self::TYPES[$mime] ?? null;
            if ($ext === null || $file->getSize() > self::MAX_KB * 1024) {
                throw ValidationException::withMessages(['file' => __('Upload a JPG, PNG, WebP or PDF of up to 10 MB.')]);
            }
            $path = $file->storeAs("dental/{$patient->organization_id}/{$patient->id}", Str::uuid().'.'.$ext, self::DISK);
            $name = Str::limit(preg_replace('/[^\w.\- ]+/u', '_', $file->getClientOriginalName()) ?: 'file.'.$ext, 200, '');
            $size = $file->getSize();
        }

        try {
            return DB::transaction(function () use ($patient, $data, $path, $mime, $name, $size) {
                $a = new DentalAttachment([
                    'patient_id' => $patient->id, 'dental_plan_id' => $data['dental_plan_id'] ?? null, 'dental_plan_item_id' => $data['dental_plan_item_id'] ?? null,
                    'kind' => $data['kind'], 'title' => $data['title'], 'tooth' => $data['tooth'] ?? null,
                    'taken_on' => $data['taken_on'] ?? today()->toDateString(), 'signed_by' => $data['signed_by'] ?? null, 'notes' => $data['notes'] ?? null,
                ]);
                $a->forceFill(['organization_id' => $patient->organization_id, 'branch_id' => $patient->branch_id,
                    'path' => $path, 'mime' => $mime, 'original_name' => $name, 'size' => $size])->save();

                return $a;
            });
        } catch (\Throwable $e) {
            if ($path) {
                Storage::disk(self::DISK)->delete($path);   // no orphaned file if the row could not be saved
            }
            throw $e;
        }
    }

    /** Archive: the record leaves the lists but the row and the file are kept (clinical records are not destroyed). */
    public function archive(DentalAttachment $attachment): void
    {
        $attachment->delete();
    }

    public function respond(DentalAttachment $attachment, bool $inline): StreamedResponse
    {
        abort_unless($attachment->hasFile() && Storage::disk(self::DISK)->exists($attachment->path), 404);
        $safeInline = $inline && $attachment->mime !== null && isset(self::TYPES[$attachment->mime]);

        return Storage::disk(self::DISK)->response($attachment->path, $attachment->original_name ?: basename($attachment->path), [
            'Content-Type' => $attachment->mime,
            'Content-Disposition' => ($safeInline ? 'inline' : 'attachment').'; filename="'.addcslashes($attachment->original_name ?: basename($attachment->path), '"\\').'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox",
        ]);
    }
}
