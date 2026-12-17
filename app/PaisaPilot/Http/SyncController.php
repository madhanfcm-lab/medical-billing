<?php

namespace App\PaisaPilot\Http;

use App\PaisaPilot\Services\RecordSchema;
use App\PaisaPilot\Services\RecordStore;
use App\PaisaPilot\Services\SyncEngine;
use App\PaisaPilot\Support\Epoch;
use App\PaisaPilot\Support\Input;
use App\PaisaPilot\Support\Limit;
use App\PaisaPilot\Support\PpException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

/** Personal sync: push, pull, export and removal of the online copy. */
class SyncController
{
    public function __construct(private readonly SyncEngine $engine, private readonly RecordStore $records) {}

    public function mutations(Request $request): JsonResponse
    {
        $user = $request->attributes->get('pp_user');
        $in = Input::body($request, ['ownerId', 'dataEpoch', 'mutations']);
        if (($in->ownerId ?? null) !== (int) $user->id) {
            throw new PpException(403, 'owner_mismatch', 'These changes belong to another account.');
        }
        $epoch = is_int($in->dataEpoch ?? null) ? $in->dataEpoch : 0;
        DB::transaction(fn () => Epoch::require($user->id, $epoch), 3);
        $list = $in->mutations ?? null;
        if (! is_array($list) || count($list) > config('paisapilot.limits.mutations_per_push')) {
            throw PpException::invalid(['mutations' => ['Send a list of up to 50 mutations.']]);
        }

        $results = [];
        foreach ($list as $m) {
            if (! is_object($m) || ! is_string($m->mutationId ?? null) || ! preg_match('/^[0-9a-fA-F-]{36}$/', $m->mutationId) || ! is_array($m->changes ?? null)) {
                throw PpException::invalid(['mutations' => ['Each mutation needs a UUID mutationId and a list of changes.']]);
            }
            $problem = $this->shape($m);
            $results[] = $problem ? $this->engine->rejected($user->id, $m, 'validation_failed', $problem) : $this->engine->apply($user->id, $m, $epoch);
        }

        return response()->json(['data' => ['results' => $results], 'meta' => ['headRev' => (int) DB::table('pp_users')->where('id', $user->id)->value('head_rev')]]);
    }

    private function shape(object $m): ?string
    {
        if (count($m->changes) > config('paisapilot.limits.changes_per_mutation')) {
            return 'Too many changes in one mutation.';
        }
        $seen = [];
        foreach ($m->changes as $c) {
            if (! is_object($c) || ! isset(RecordSchema::STORES[$c->store ?? '']) || ! is_string($c->id ?? null) || $c->id === '' || strlen($c->id) > 80
                || ! in_array($c->op ?? null, ['put', 'delete'], true) || ! is_int($c->baseRev ?? null) || $c->baseRev < 0) {
                return 'A change is not valid.';
            }
            if (isset($seen["$c->store:$c->id"])) {
                return 'A record appears twice in one mutation.';
            }
            $seen["$c->store:$c->id"] = true;
            if ($c->op === 'put') {
                if (! is_object($c->data ?? null) || ($c->data->id ?? null) !== $c->id) {
                    return 'data.id must match the change id.';
                }
                if ($problem = RecordSchema::check($c->store, $c->data)) {
                    return "$c->store $c->id: $problem.";
                }
            }
        }

        return null;
    }

    /** Everything after `since`, oldest revision first. A page never splits a revision. */
    public function changes(Request $request): JsonResponse
    {
        $user = $request->attributes->get('pp_user');
        $since = max(0, (int) $request->query('since', 0));
        $limit = min(max(1, (int) $request->query('limit', 500)), (int) config('paisapilot.limits.page'));
        $head = (int) $user->head_rev;
        if ($since > $head) {
            throw new PpException(409, 'cursor_ahead', 'The server holds older data than this device.', ['headRev' => $head, 'dataEpoch' => (int) $user->data_epoch]);
        }

        // The highest revision that fits: look at the revisions of the next `limit` records across all stores.
        $revs = [];
        foreach (RecordSchema::STORES as $table) {
            $revs = array_merge($revs, DB::table($table)->where('user_id', $user->id)->where('rev', '>', $since)->where('rev', '<=', $head)->orderBy('rev')->limit($limit + 1)->pluck('rev')->all());
        }
        sort($revs);
        $upTo = count($revs) > $limit ? (int) $revs[$limit - 1] : $head;

        $changes = [];
        foreach (RecordSchema::STORES as $store => $table) {
            foreach (DB::table($table)->where('user_id', $user->id)->where('rev', '>', $since)->where('rev', '<=', $upTo)->orderBy('rev')->get() as $row) {
                $changes[] = $this->records->change($store, $row);
            }
        }
        usort($changes, fn ($a, $b) => $a['rev'] <=> $b['rev']);

        return response()->json(['data' => ['changes' => $changes], 'meta' => [
            'nextSince' => $upTo, 'hasMore' => $upTo < $head, 'headRev' => $head, 'dataEpoch' => (int) $user->data_epoch,
        ]]);
    }

    /** The app's own backup file shape, receipts included, so it can be restored without the server. */
    public function export(Request $request): JsonResponse
    {
        $user = $request->attributes->get('pp_user');
        Limit::hit("export:$user->id", 6, 3600);
        $data = [];
        foreach (RecordSchema::STORES as $store => $table) {
            if ($store === 'householdShares') {
                continue;
            }
            $data[$store] = DB::table($table)->where('user_id', $user->id)->whereNull('deleted_at')->orderBy('id')->pluck('data')->map(fn ($d) => json_decode($d))->all();
        }
        foreach ($data['transactions'] as $t) {
            if (isset($t->receiptRef)) {
                $bytes = Storage::disk('local')->get("paisapilot/$user->id/{$t->receiptRef->sha256}");
                if ($bytes !== null) {
                    $t->receipt = ['name' => $t->receiptRef->name, 'mime' => $t->receiptRef->mime, 'dataUrl' => "data:{$t->receiptRef->mime};base64,".base64_encode($bytes)];
                }
                unset($t->receiptRef);
            }
        }
        $data['preferences'] = ['theme' => 'system', 'emiReminders' => true, 'reminderTime' => '09:00', 'quickAddNotification' => false, 'updatedAt' => now()->toIso8601ZuluString()];

        return response()->json(['data' => ['app' => 'finance-manager', 'schemaVersion' => 1, 'exportedAt' => now()->toIso8601ZuluString(), 'data' => $data]]);
    }

    public function destroy(Request $request): JsonResponse
    {
        $user = $request->attributes->get('pp_user');
        $password = Input::body($request, ['password'])->password ?? null;
        Limit::hit("confirm:$user->id", 10, 3600);
        if (! is_string($password) || ! Hash::check($password, $user->password)) {
            throw new PpException(403, 'forbidden', 'That password is not correct.');
        }
        DB::transaction(function () use ($user) {
            DB::table('pp_users')->where('id', $user->id)->lockForUpdate()->first();
            $this->records->purge($user->id);
            // Other devices see cursor_ahead or a new epoch and ask before uploading again.
            DB::table('pp_users')->where('id', $user->id)->update(['head_rev' => 0, 'storage_bytes' => 0, 'data_epoch' => $user->data_epoch + 1]);
        }, 3);
        $this->records->deleteFiles($user->id);

        return response()->json(['data' => (object) []]);
    }
}
