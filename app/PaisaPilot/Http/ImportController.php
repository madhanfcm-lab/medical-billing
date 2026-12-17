<?php

namespace App\PaisaPilot\Http;

use App\PaisaPilot\Services\RecordSchema;
use App\PaisaPilot\Services\RecordStore;
use App\PaisaPilot\Services\Rules;
use App\PaisaPilot\Support\Epoch;
use App\PaisaPilot\Support\Input;
use App\PaisaPilot\Support\PpException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** First upload of a phone's data: staged in chunks, then applied in one transaction or not at all. */
class ImportController
{
    private const MAX_CHUNKS = 400;

    public function __construct(private readonly RecordStore $records, private readonly Rules $rules) {}

    public function start(Request $request): JsonResponse
    {
        $user = $request->attributes->get('pp_user');
        $in = Input::body($request, ['ownerId', 'dataEpoch', 'schemaVersion', 'counts', 'checksum', 'chunks']);
        if (($in->ownerId ?? null) !== (int) $user->id) {
            throw new PpException(403, 'owner_mismatch', 'This data belongs to another account.');
        }
        if (($in->schemaVersion ?? null) !== 1) {
            throw new PpException(426, 'upgrade_required', 'This data version is not supported.');
        }
        if (! is_object($in->counts ?? null) || ! is_string($in->checksum ?? null) || ! preg_match('/^[a-f0-9]{64}$/', $in->checksum)
            || ! is_int($in->chunks ?? null) || $in->chunks < 1 || $in->chunks > self::MAX_CHUNKS) {
            throw PpException::invalid(['import' => ['counts, checksum and chunks are required.']]);
        }
        DB::transaction(fn () => Epoch::require($user->id, $in->dataEpoch ?? null), 3);
        $this->requireEmpty($user->id);
        $this->discard($user->id);
        $id = (string) Str::uuid();
        $expires = now()->addHours(2);
        DB::table('pp_imports')->insert(['id' => $id, 'user_id' => $user->id, 'counts' => RecordStore::json($in->counts), 'checksum' => $in->checksum, 'chunks' => $in->chunks, 'expires_at' => $expires]);

        return response()->json(['data' => ['importId' => $id, 'expiresAt' => $expires->utc()->toIso8601ZuluString()]], 201);
    }

    public function chunk(Request $request, string $id, int $n): JsonResponse
    {
        $import = $this->mine($request, $id);
        $raw = Input::raw($request);
        $in = Input::body($request, ['records']);
        if ($n < 1 || $n > $import->chunks || ! is_array($in->records ?? null) || count($in->records) > config('paisapilot.limits.records_per_chunk')) {
            throw PpException::invalid(['records' => ['Send up to 500 records for a chunk that belongs to this import.']]);
        }
        DB::table('pp_import_chunks')->updateOrInsert(['import_id' => $id, 'n' => $n], ['payload' => $raw]);

        return response()->json(['data' => ['received' => count($in->records)]]);
    }

    public function commit(Request $request, string $id): JsonResponse
    {
        $user = $request->attributes->get('pp_user');
        $import = $this->mine($request, $id);
        // Give a web request more time for a large upload; never impose a limit where there is none (console, tests).
        $limit = (int) ini_get('max_execution_time');
        if ($limit > 0 && $limit < 120) {
            set_time_limit(120);
        }

        $result = DB::transaction(function () use ($user, $import) {
            $head = (int) DB::table('pp_users')->where('id', $user->id)->lockForUpdate()->value('head_rev');
            $this->requireEmpty($user->id);

            // checksum: SHA-256 of the raw chunk bodies, in order
            $hash = hash_init('sha256');
            for ($n = 1; $n <= $import->chunks; $n++) {
                $payload = DB::table('pp_import_chunks')->where('import_id', $import->id)->where('n', $n)->value('payload');
                if ($payload === null) {
                    throw PpException::invalid(['chunks' => ["Chunk $n has not arrived."]]);
                }
                hash_update($hash, $payload);
            }
            if (hash_final($hash) !== $import->checksum) {
                throw new PpException(422, 'checksum_mismatch', 'The upload is damaged. Start again.');
            }

            $put = $counts = [];
            $rev = $head;
            for ($n = 1; $n <= $import->chunks; $n++) {
                $records = json_decode(DB::table('pp_import_chunks')->where('import_id', $import->id)->where('n', $n)->value('payload'))->records;
                if (! $records) {
                    continue;
                }
                $rev++;   // one revision per chunk, so that pulls can page
                $rows = [];
                foreach ($records as $i => $r) {
                    $store = is_object($r) ? ($r->store ?? '') : '';
                    if (! isset(RecordSchema::STORES[$store]) || ! is_object($r->data ?? null) || ($r->id ?? null) !== ($r->data->id ?? false)) {
                        throw PpException::invalid(['records' => ["Chunk $n, item $i is not valid."]]);
                    }
                    if ($problem = RecordSchema::check($store, $r->data)) {
                        throw PpException::invalid(['records' => ["$store $r->id: $problem."]]);
                    }
                    if (isset($put[$store][$r->id])) {
                        throw PpException::invalid(['records' => ["$store $r->id appears twice."]]);
                    }
                    $put[$store][$r->id] = $r->id;
                    $counts[$store] = ($counts[$store] ?? 0) + 1;
                    $rows[$store][] = $this->records->row($user->id, $store, $r->data, $rev, null);
                }
                foreach ($rows as $store => $list) {
                    $table = RecordSchema::STORES[$store];
                    // replaces leftovers (e.g. categories or tombstones) with the same ids
                    DB::table($table)->where('user_id', $user->id)->whereIn('id', array_column($list, 'id'))->delete();
                    foreach (array_chunk($list, 200) as $batch) {
                        DB::table($table)->insert($batch);
                    }
                }
            }
            foreach (get_object_vars(json_decode($import->counts)) as $store => $expected) {
                if (($counts[$store] ?? 0) !== $expected) {
                    throw PpException::invalid(['counts' => ["Expected $expected in $store."]]);
                }
            }
            if ($broken = $this->rules->check($user->id, array_map('array_values', $put), [])) {
                throw PpException::invalid(['records' => [$broken[1]]]);
            }
            DB::table('pp_users')->where('id', $user->id)->update(['head_rev' => $rev]);
            $this->discard($user->id);

            return ['headRev' => $rev, 'counts' => (object) $counts];
        }, 3);

        return response()->json(['data' => $result]);
    }

    public function abandon(Request $request, string $id): JsonResponse
    {
        $this->mine($request, $id);
        $this->discard($request->attributes->get('pp_user')->id);

        return response()->json(['data' => (object) []]);
    }

    private function mine(Request $request, string $id): object
    {
        $import = DB::table('pp_imports')->where('id', $id)->where('user_id', $request->attributes->get('pp_user')->id)->where('expires_at', '>', now())->first();
        if (! $import) {
            throw new PpException(404, 'not_found', 'This upload no longer exists.');
        }

        return $import;
    }

    private function requireEmpty(int $userId): void
    {
        foreach (['pp_accounts', 'pp_transactions', 'pp_loans'] as $table) {
            if (DB::table($table)->where('user_id', $userId)->whereNull('deleted_at')->exists()) {
                throw new PpException(409, 'import_not_empty', 'The online copy already holds data.');
            }
        }
    }

    private function discard(int $userId): void
    {
        $ids = DB::table('pp_imports')->where('user_id', $userId)->pluck('id');
        DB::table('pp_import_chunks')->whereIn('import_id', $ids)->delete();
        DB::table('pp_imports')->whereIn('id', $ids)->delete();
    }
}
