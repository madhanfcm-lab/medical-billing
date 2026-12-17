<?php

namespace App\PaisaPilot\Http;

use App\PaisaPilot\Support\Epoch;
use App\PaisaPilot\Support\Input;
use App\PaisaPilot\Support\PpException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/** Receipt files, addressed by their SHA-256, private to the person, kept outside the web root. */
class ReceiptController
{
    private const SIGNATURES = [
        'image/jpeg' => "\xFF\xD8\xFF", 'image/png' => "\x89PNG", 'image/webp' => 'RIFF', 'application/pdf' => '%PDF',
    ];

    public function store(Request $request, string $sha): JsonResponse
    {
        $user = $request->attributes->get('pp_user');
        $bytes = Input::raw($request, (int) config('paisapilot.limits.receipt_bytes'));
        $mime = strtolower(trim(explode(';', (string) $request->header('Content-Type'))[0]));
        if (! isset(self::SIGNATURES[$mime]) || ! str_starts_with($bytes, self::SIGNATURES[$mime])) {
            throw PpException::invalid(['receipt' => ['Only JPEG, PNG, WebP or PDF files are accepted.']]);
        }
        if (! hash_equals($sha, hash('sha256', $bytes))) {
            throw new PpException(422, 'checksum_mismatch', 'The file does not match its address.');
        }

        $epoch = (int) $request->header('X-PP-Data-Epoch');
        DB::transaction(function () use ($user, $sha, $bytes, $mime, $epoch) {
            Epoch::require($user->id, $epoch);
            $used = (int) DB::table('pp_users')->where('id', $user->id)->lockForUpdate()->value('storage_bytes');
            if (DB::table('pp_receipts')->where('user_id', $user->id)->where('sha256', $sha)->exists()) {
                return;
            }
            if ($used + strlen($bytes) > config('paisapilot.limits.storage_bytes')) {
                throw new PpException(507, 'storage_full', 'Your online storage is full.');
            }
            Storage::disk('local')->put("paisapilot/$user->id/$sha", $bytes);
            DB::table('pp_receipts')->insert(['user_id' => $user->id, 'sha256' => $sha, 'mime' => $mime, 'size' => strlen($bytes), 'path' => "paisapilot/$user->id/$sha", 'created_at' => now()]);
            DB::table('pp_users')->where('id', $user->id)->update(['storage_bytes' => $used + strlen($bytes)]);
        }, 3);

        return response()->json(['data' => ['size' => strlen($bytes)]], 201);
    }

    public function show(Request $request, string $sha): Response
    {
        $user = $request->attributes->get('pp_user');
        $row = DB::table('pp_receipts')->where('user_id', $user->id)->where('sha256', $sha)->first();
        $bytes = $row ? Storage::disk('local')->get("paisapilot/$user->id/$sha") : null;
        if ($bytes === null) {
            throw new PpException(404, 'not_found', 'Not found.');
        }

        return response($bytes, 200, ['Content-Type' => $row->mime, 'Content-Disposition' => 'attachment', 'X-Content-Type-Options' => 'nosniff']);
    }
}
