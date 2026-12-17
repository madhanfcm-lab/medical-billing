<?php

namespace Tests\Feature\PaisaPilot;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/** Test cases C1–C5, K1–K3, R2, R6, S2, S10 of the approved plan. */
class SyncTest extends PaisaPilotTestCase
{
    public function test_push_pull_round_trip_keeps_data_exactly(): void
    {
        [$token, $user] = $this->seeded();
        // spaces and empty strings must survive the application's global trimming middleware
        $result = $this->push($token, $user, [$this->change('transactions', 't1', ['merchant' => '  Fresh Mart ', 'notes' => '', 'tags' => []])]);
        $this->assertSame(['applied', 2], [$result['status'], $result['rev']]);

        $page = $this->pp('GET', 'sync/changes?since=1', null, $token)->assertOk()->assertJsonPath('meta.headRev', 2)->assertJsonPath('meta.hasMore', false)->json('data.changes');
        $this->assertCount(1, $page);
        $this->assertSame('  Fresh Mart ', $page[0]['data']['merchant']);
        $this->assertSame('', $page[0]['data']['notes']);
        $this->assertSame([], $page[0]['data']['tags']);
    }

    public function test_resent_mutation_is_reported_as_duplicate(): void
    {
        [$token, $user] = $this->seeded();
        $id = (string) Str::uuid();
        $first = $this->push($token, $user, [$this->change('transactions', 't1')], $id);
        $again = $this->push($token, $user, [$this->change('transactions', 't1')], $id);
        $this->assertSame(['duplicate', $first['rev']], [$again['status'], $again['rev']]);
        $this->assertSame(1, DB::table('pp_transactions')->count());
    }

    public function test_conflicts_chained_edits_and_deletes(): void
    {
        [$token, $user] = $this->seeded();
        $rev = $this->push($token, $user, [$this->change('transactions', 't1')])['rev'];

        // three offline edits of one record, each naming the one before
        [$m1, $m2, $m3] = [(string) Str::uuid(), (string) Str::uuid(), (string) Str::uuid()];
        foreach ([[$m1, 6000, null], [$m2, 7000, $m1], [$m3, 8000, $m2]] as [$id, $amount, $before]) {
            $change = $this->change('transactions', 't1', ['amount' => $amount], $rev, $before ? ['baseMutationId' => $before] : []);
            $this->assertSame('applied', $this->push($token, $user, [$change], $id)['status']);
        }

        // another device that still has the old revision
        $stale = $this->push($token, $user, [$this->change('transactions', 't1', ['amount' => 9999], $rev)]);
        $this->assertSame('conflict', $stale['status']);
        $this->assertSame(8000, $stale['current'][0]['data']['amount']);
        $this->assertSame('conflict', $this->push($token, $user, [$this->removal('transactions', 't1', $rev)])['status']);

        // identical content and deleting what is already deleted pass
        $now = $stale['current'][0]['rev'];
        $this->assertSame('applied', $this->push($token, $user, [$this->change('transactions', 't1', ['amount' => 8000], 0)])['status']);
        $gone = $this->push($token, $user, [$this->removal('transactions', 't1', $now)]);
        $this->assertSame('applied', $gone['status']);
        $this->assertSame('applied', $this->push($token, $user, [$this->removal('transactions', 't1', 0)])['status']);
        // undo restores it once
        $this->assertSame('applied', $this->push($token, $user, [$this->change('transactions', 't1', [], $gone['rev'])])['status']);
        $this->assertSame(1, DB::table('pp_transactions')->whereNull('deleted_at')->count());
    }

    public function test_a_broken_mutation_changes_nothing(): void
    {
        [$token, $user] = $this->seeded();
        $r = $this->push($token, $user, [$this->change('transactions', 't1'), $this->change('transactions', 't2', ['accountId' => 'nope'])]);
        $this->assertSame(['rejected', 'missing_reference'], [$r['status'], $r['code']]);
        $this->assertSame(0, DB::table('pp_transactions')->count());
        $this->assertSame(1, (int) DB::table('pp_users')->value('head_rev'));

        $this->push($token, $user, [$this->change('transactions', 't1')]);
        $this->assertSame('record_in_use', $this->push($token, $user, [$this->removal('accounts', 'acc1', 1)])['code']);
        $this->assertSame('validation_failed', $this->push($token, $user, [$this->change('transactions', 't3', ['amount' => 0])])['code']);
        $this->assertSame('validation_failed', $this->push($token, $user, [$this->change('transactions', 't3', ['amount' => 1.5])])['code']);
    }

    public function test_the_same_instalment_cannot_be_paid_twice(): void
    {
        [$token, $user] = $this->seeded();
        $this->push($token, $user, [$this->change('loans', 'loan1')]);
        $pay = fn (string $p) => [
            $this->change('emiPayments', $p),
            $this->change('transactions', "txn-$p", ['amount' => 10000, 'linkedEmiId' => 'loan1', 'emiPaymentId' => $p]),
        ];
        $this->assertSame('applied', $this->push($token, $user, $pay('p1'))['status']);
        $second = $this->push($token, $user, $pay('p2'));
        $this->assertSame(['rejected', 'installment_overpaid'], [$second['status'], $second['code']]);
        $this->assertSame(1, DB::table('pp_transactions')->count());

        $orphan = $this->push($token, $user, [$this->change('emiPayments', 'p3', ['installmentNumber' => 2])]);
        $this->assertSame('emi_pair_broken', $orphan['code']);
    }

    public function test_refunds_lending_names_and_budgets(): void
    {
        [$token, $user] = $this->seeded();
        $this->push($token, $user, [$this->change('transactions', 't1')]);
        $refund = fn (string $id) => [$this->change('transactions', $id, ['type' => 'refund', 'reversalOf' => 't1'])];
        $this->assertSame('applied', $this->push($token, $user, $refund('r1'))['status']);
        $this->assertSame('refund_exceeds_expense', $this->push($token, $user, $refund('r2'))['code']);

        $lend = fn (string $id, string $type, int $amount) => ['store' => 'transactions', 'id' => $id, 'op' => 'put', 'baseRev' => 0,
            'data' => collect($this->record('transactions', $id, ['type' => $type, 'amount' => $amount, 'counterparty' => ' Kumar  S ']))->except('categoryId')->all()];
        $this->assertSame('applied', $this->push($token, $user, [$lend('l1', 'lend', 1000)])['status']);
        $this->assertSame('repayment_exceeds_lent', $this->push($token, $user, [$lend('l2', 'lend_return', 1001)])['code']);

        $this->assertSame('duplicate_name', $this->push($token, $user, [$this->change('accounts', 'acc2', ['name' => ' account ACC1 '])])['code']);
        $this->assertSame('applied', $this->push($token, $user, [$this->change('budgets', 'b1')])['status']);
        $this->assertSame('duplicate_budget', $this->push($token, $user, [$this->change('budgets', 'b2')])['code']);
    }

    public function test_two_devices_spending_the_last_balance_or_applying_one_template(): void
    {
        [$token, $user] = $this->seeded();   // opening balance 100000
        foreach (['t1', 't2'] as $id) {   // balances are deliberately not enforced: the money has already moved
            $this->assertSame('applied', $this->push($token, $user, [$this->change('transactions', $id, ['amount' => 90000])])['status']);
        }
        // a recurring template gives both devices the same transaction id
        $apply = fn (string $at) => [$this->change('transactions', 'txn-tpl1-2026-12', ['createdAt' => $at])];
        $this->assertSame('applied', $this->push($token, $user, $apply('2026-12-01T09:00:00Z'))['status']);
        $this->assertSame('conflict', $this->push($token, $user, $apply('2026-12-01T09:05:00Z'))['status']);
        $this->assertSame(3, DB::table('pp_transactions')->count());
    }

    public function test_a_failed_query_is_logged_without_its_values(): void
    {
        [$token, $user] = $this->seeded();
        // fail the history write without touching the schema (MySQL cannot drop a table inside the test's transaction)
        DB::connection()->beforeExecuting(function (string $sql, array $bindings) {
            if (str_contains($sql, 'pp_history')) {
                throw new QueryException(DB::getDefaultConnection(), $sql, $bindings, new \PDOException('forced failure with PRIVATE-NAME'));
            }
        });
        $logged = [];
        Log::listen(function ($e) use (&$logged) {
            $logged[] = $e->message.' '.json_encode(array_map(fn ($v) => $v instanceof \Throwable ? $v->getMessage() : $v, $e->context));
        });
        $this->pp('POST', 'sync/mutations', ['ownerId' => $user, 'dataEpoch' => 1, 'mutations' => [
            ['mutationId' => (string) Str::uuid(), 'createdAt' => '2026-12-01T10:00:00Z', 'changes' => [$this->change('accounts', 'acc1', ['name' => 'PRIVATE-NAME'], 1)]],
        ]], $token)->assertStatus(500)->assertExactJson(['error' => ['code' => 'server_error', 'message' => 'Something went wrong. Try again later.', 'details' => []]]);
        $this->assertNotEmpty($logged);
        $this->assertStringNotContainsString('PRIVATE-NAME', implode("\n", $logged));
        $this->assertStringNotContainsString('Account acc1', implode("\n", $logged));
    }

    public function test_one_person_never_reaches_another(): void
    {
        [$token, $user] = $this->seeded();
        [$other, $otherId] = $this->account('ravi');

        $this->pp('POST', 'sync/mutations', ['ownerId' => $user, 'dataEpoch' => 1, 'mutations' => [
            ['mutationId' => (string) Str::uuid(), 'createdAt' => '2026-12-01T10:00:00Z', 'changes' => [$this->change('accounts', 'x1')]],
        ]], $other)->assertForbidden()->assertJsonPath('error.code', 'owner_mismatch');
        $this->assertSame(1, DB::table('pp_accounts')->count(), 'nothing written');
        $this->pp('GET', 'sync/changes', null, $other)->assertOk()->assertJsonCount(0, 'data.changes');
        // the same ids belong to whoever sends them
        $this->assertSame('applied', $this->push($other, $otherId, [$this->change('accounts', 'acc1', ['name' => 'Ravi bank'])])['status']);
        $this->assertSame('Account acc1', json_decode(DB::table('pp_accounts')->where('user_id', $user)->value('data'))->name);

        $png = "\x89PNG\r\n\x1a\nfake";
        $sha = hash('sha256', $png);
        $this->call('PUT', "/api/pp/v1/receipts/$sha", [], [], [], ['CONTENT_TYPE' => 'image/png', 'HTTP_AUTHORIZATION' => "Bearer $token", 'HTTP_X_PP_DATA_EPOCH' => '1'], $png)->assertCreated();
        $this->pp('GET', "receipts/$sha", null, $other)->assertNotFound();
        $this->pp('HEAD', "receipts/$sha", null, $token)->assertOk();
        $this->assertSame($png, $this->pp('GET', "receipts/$sha", null, $token)->assertOk()->getContent());
    }

    public function test_receipts_are_checked_and_exported(): void
    {
        [$token, $user] = $this->seeded();
        $png = "\x89PNG\r\n\x1a\nfake";
        $sha = hash('sha256', $png);
        $ref = ['name' => 'bill.png', 'mime' => 'image/png', 'sha256' => $sha, 'size' => strlen($png)];
        $this->assertSame('missing_reference', $this->push($token, $user, [$this->change('transactions', 't1', ['receiptRef' => $ref])])['code']);

        $upload = fn (string $address, string $bytes) => $this->call('PUT', "/api/pp/v1/receipts/$address", [], [], [], ['CONTENT_TYPE' => 'image/png', 'HTTP_AUTHORIZATION' => "Bearer $token", 'HTTP_X_PP_DATA_EPOCH' => '1'], $bytes);
        $upload(str_repeat('a', 64), $png)->assertStatus(422);
        $upload(hash('sha256', 'not a picture'), 'not a picture')->assertStatus(422);
        $upload($sha, $png)->assertCreated();
        $this->assertSame('applied', $this->push($token, $user, [$this->change('transactions', 't1', ['receiptRef' => $ref])])['status']);

        $this->pp('GET', 'sync/export', null, $token)->assertOk()->assertJsonPath('data.app', 'finance-manager')
            ->assertJsonPath('data.data.transactions.0.receipt.dataUrl', 'data:image/png;base64,'.base64_encode($png))
            ->assertJsonMissingPath('data.data.transactions.0.receiptRef');
    }

    public function test_delete_online_copy_and_cursor_ahead(): void
    {
        [$token, $user] = $this->seeded();
        $this->pp('DELETE', 'sync/data', ['password' => 'wrong password here'], $token)->assertForbidden();
        $this->pp('DELETE', 'sync/data', ['password' => self::PASSWORD], $token)->assertOk();
        $this->assertSame(0, DB::table('pp_accounts')->count());
        $this->pp('GET', 'sync/changes?since=1', null, $token)->assertStatus(409)->assertJsonPath('error.code', 'cursor_ahead')->assertJsonPath('error.details.dataEpoch', 2);
    }

    public function test_a_second_phone_cannot_put_deleted_data_back(): void
    {
        [$token, $user] = $this->seeded();
        $this->pp('DELETE', 'sync/data', ['password' => self::PASSWORD], $token)->assertOk();

        $queued = ['ownerId' => $user, 'dataEpoch' => 1, 'mutations' => [
            ['mutationId' => (string) Str::uuid(), 'createdAt' => '2026-12-01T10:00:00Z', 'changes' => [$this->change('accounts', 'offline')]],
        ]];
        $this->pp('POST', 'sync/mutations', $queued, $token)->assertStatus(409)->assertJsonPath('error.code', 'data_epoch_mismatch')->assertJsonPath('error.details.dataEpoch', 2);
        $this->pp('POST', 'sync/mutations', array_diff_key($queued, ['dataEpoch' => 1]), $token)->assertStatus(409);
        $this->pp('POST', 'sync/imports', ['ownerId' => $user, 'dataEpoch' => 1, 'schemaVersion' => 1, 'counts' => (object) [], 'checksum' => str_repeat('0', 64), 'chunks' => 1], $token)->assertStatus(409);
        $png = "\x89PNG\r\n\x1a\nfake";
        $this->call('PUT', '/api/pp/v1/receipts/'.hash('sha256', $png), [], [], [], ['CONTENT_TYPE' => 'image/png', 'HTTP_AUTHORIZATION' => "Bearer $token", 'HTTP_X_PP_DATA_EPOCH' => '1'], $png)->assertStatus(409);
        $this->assertSame(0, DB::table('pp_accounts')->count() + DB::table('pp_receipts')->count() + DB::table('pp_imports')->count());
    }

    public function test_pages_never_split_a_revision(): void
    {
        [$token, $user] = $this->seeded();   // rev 1 holds two records
        $this->push($token, $user, [$this->change('transactions', 't1')]);
        $first = $this->pp('GET', 'sync/changes?since=0&limit=1', null, $token)->assertOk()->json();
        $this->assertCount(2, $first['data']['changes']);
        $this->assertSame([1, true], [$first['meta']['nextSince'], $first['meta']['hasMore']]);
        $this->pp('GET', 'sync/changes?since=1&limit=1', null, $token)->assertJsonCount(1, 'data.changes')->assertJsonPath('meta.hasMore', false);
    }

    public function test_first_upload_is_all_or_nothing(): void
    {
        [$token, $user] = $this->account();
        $item = fn (string $store, string $id, array $extra = []) => ['store' => $store, 'id' => $id, 'data' => $this->record($store, $id, $extra)];
        $upload = function (array $chunks, ?string $checksum = null) use ($token, $user) {
            $bodies = array_map(fn ($records) => json_encode(['records' => $records]), $chunks);
            $counts = collect($chunks)->flatten(1)->countBy('store')->all();
            $id = $this->pp('POST', 'sync/imports', ['ownerId' => $user, 'dataEpoch' => 1, 'schemaVersion' => 1, 'counts' => $counts, 'checksum' => $checksum ?? hash('sha256', implode('', $bodies)), 'chunks' => count($bodies)], $token)
                ->assertCreated()->json('data.importId');
            foreach ($chunks as $i => $records) {
                $this->pp('PUT', 'sync/imports/'.$id.'/chunks/'.($i + 1), ['records' => $records], $token)->assertOk()->assertJsonPath('data.received', count($records));
            }

            return $this->pp('POST', "sync/imports/$id/commit", null, $token);
        };
        $good = [[$item('accounts', 'acc1'), $item('categories', 'cat1')], [$item('transactions', 't1'), $item('transactions', 't2')]];

        $upload($good, str_repeat('0', 64))->assertStatus(422)->assertJsonPath('error.code', 'checksum_mismatch');
        $upload([$good[0], [$item('transactions', 't1', ['accountId' => 'nope'])]])->assertStatus(422);
        $this->assertSame(0, DB::table('pp_accounts')->count() + DB::table('pp_transactions')->count());

        $upload($good)->assertOk()->assertJsonPath('data.headRev', 2)->assertJsonPath('data.counts.transactions', 2);
        $this->pp('POST', 'sync/imports', ['ownerId' => $user, 'dataEpoch' => 1, 'schemaVersion' => 1, 'counts' => (object) [], 'checksum' => str_repeat('0', 64), 'chunks' => 1], $token)
            ->assertStatus(409)->assertJsonPath('error.code', 'import_not_empty');
    }

    public function test_oversized_requests_are_refused(): void
    {
        [$token, $user] = $this->account();
        config(['paisapilot.limits.body_bytes' => 100]);
        $this->pp('POST', 'sync/mutations', ['ownerId' => $user, 'dataEpoch' => 1, 'mutations' => [], 'padding' => str_repeat('x', 200)], $token)->assertStatus(413);
    }
}
