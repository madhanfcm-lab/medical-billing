<?php

namespace Tests\Feature\PaisaPilot;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

abstract class PaisaPilotTestCase extends TestCase
{
    use RefreshDatabase;

    protected const PASSWORD = 'correct horse battery';

    protected function setUp(): void
    {
        parent::setUp();
        config(['paisapilot.enabled' => true, 'paisapilot.registration' => true]);
        Storage::fake('local');
    }

    protected function device(string $uuid = 'device-0001'): array
    {
        return ['uuid' => $uuid, 'name' => 'Test phone', 'platform' => 'android', 'appVersion' => '1.1.0'];
    }

    /** Register and return [token, userId, response data]. */
    protected function account(string $username = 'asha'): array
    {
        RateLimiter::clear('pp:register-hour:127.0.0.1');
        $data = $this->pp('POST', 'auth/register', [
            'name' => ucfirst($username), 'username' => $username, 'password' => self::PASSWORD,
            'passwordConfirmation' => self::PASSWORD, 'device' => $this->device(),
        ])->assertCreated()->json('data');

        return [$data['token'], $data['user']['id'], $data];
    }

    protected function pp(string $method, string $path, ?array $body = null, ?string $token = null, array $headers = []): TestResponse
    {
        $server = ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json'];
        if ($token) {
            $server['HTTP_AUTHORIZATION'] = "Bearer $token";
        }
        foreach ($headers as $k => $v) {
            $server['HTTP_'.strtoupper(str_replace('-', '_', $k))] = $v;
        }

        return $this->call($method, "/api/pp/v1/$path", [], [], [], $server, $body === null ? null : json_encode($body === [] ? (object) [] : $body));
    }

    protected function record(string $store, string $id, array $extra = []): array
    {
        $at = '2026-12-01T10:00:00.000Z';
        $base = match ($store) {
            'accounts' => ['name' => "Account $id", 'type' => 'savings', 'openingBalance' => 100000, 'openingDate' => '2026-01-01', 'allowOverdraft' => false, 'notes' => '', 'archived' => false],
            'categories' => ['name' => "Category $id", 'kind' => 'expense', 'system' => false, 'archived' => false],
            'transactions' => ['type' => 'expense', 'amount' => 5000, 'date' => '2026-12-01', 'time' => '10:00', 'accountId' => 'acc1', 'categoryId' => 'cat1', 'merchant' => '', 'description' => '', 'notes' => '', 'tags' => []],
            'budgets' => ['month' => '2026-12', 'amount' => 100000],
            'loans' => ['name' => 'Bike', 'lender' => '', 'type' => 'vehicle', 'model' => 'manual', 'principal' => 20000, 'rateBp' => 0, 'emiAmount' => 10000, 'frequency' => 'monthly', 'startDate' => '2026-10-01', 'firstDueDate' => '2026-11-01', 'installmentCount' => 2,
                'schedule' => [['number' => 1, 'dueDate' => '2026-11-01', 'amount' => 10000, 'principal' => 10000, 'interest' => 0], ['number' => 2, 'dueDate' => '2026-12-01', 'amount' => 10000, 'principal' => 10000, 'interest' => 0]],
                'confirmations' => [], 'cancelled' => false, 'archived' => false, 'notes' => '', 'reminderDaysBefore' => 2],
            'emiPayments' => ['loanId' => 'loan1', 'kind' => 'installment', 'installmentNumber' => 1, 'amount' => 10000, 'date' => '2026-12-01', 'accountId' => 'acc1', 'transactionId' => "txn-$id", 'status' => 'active', 'notes' => ''],
        };

        return ['id' => $id] + $extra + $base + ['createdAt' => $at, 'updatedAt' => $at];
    }

    protected function change(string $store, string $id, array $extra = [], int $baseRev = 0, array $more = []): array
    {
        return ['store' => $store, 'id' => $id, 'op' => 'put', 'baseRev' => $baseRev, 'data' => $this->record($store, $id, $extra)] + $more;
    }

    protected function removal(string $store, string $id, int $baseRev): array
    {
        return ['store' => $store, 'id' => $id, 'op' => 'delete', 'baseRev' => $baseRev];
    }

    /** Push one mutation and return its result. */
    protected function push(string $token, int $owner, array $changes, ?string $mutationId = null): array
    {
        return $this->pp('POST', 'sync/mutations', ['ownerId' => $owner, 'dataEpoch' => 1, 'mutations' => [
            ['mutationId' => $mutationId ?? (string) Str::uuid(), 'createdAt' => '2026-12-01T10:00:00Z', 'changes' => $changes],
        ]], $token)->assertOk()->json('data.results.0');
    }

    /** An account with one account and one category online. */
    protected function seeded(string $username = 'asha'): array
    {
        [$token, $user] = $this->account($username);
        $this->assertSame('applied', $this->push($token, $user, [$this->change('accounts', 'acc1'), $this->change('categories', 'cat1')])['status']);

        return [$token, $user];
    }
}
