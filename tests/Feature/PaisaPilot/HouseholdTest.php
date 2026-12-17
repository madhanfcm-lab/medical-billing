<?php

namespace Tests\Feature\PaisaPilot;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Test cases S1, S3, S5–S7 and the server side of H4, H7, H11 of the approved plan. */
class HouseholdTest extends PaisaPilotTestCase
{
    /** @var array<string, array{0: string, 1: int}> */
    private array $who = [];

    private function person(string $name): array
    {
        if (! isset($this->who[$name])) {
            [$token, $id] = $this->account($name);
            $this->who[$name] = [$token, $id];
        }

        return $this->who[$name];
    }

    private function as(string $name, string $method, string $path, ?array $body = null)
    {
        return $this->pp($method, $path, $body, $this->person($name)[0]);
    }

    private function id(string $name): int
    {
        return $this->person($name)[1];
    }

    private function home(string $owner = 'asha'): string
    {
        return $this->as($owner, 'POST', 'households', ['name' => 'Home', 'consentVersion' => 1])->assertCreated()->json('data.id');
    }

    private function invite(string $h, string $by, string $username, string $role = 'member'): string
    {
        $this->person($username);
        $ref = $this->as($by, 'POST', 'users/search', ['username' => $username])->assertOk()->json('data.userRef');

        return $this->as($by, 'POST', "households/$h/invitations", ['userRef' => $ref, 'role' => $role])->assertCreated()->json('data.id');
    }

    private function join(string $h, string $username, string $role = 'member', string $by = 'asha'): void
    {
        $invitation = $this->invite($h, $by, $username, $role);
        $this->as($username, 'POST', "invitations/$invitation/accept", ['consentVersion' => 1])->assertOk();
    }

    private function share(array $over = []): array
    {
        return $over + ['mutationId' => (string) Str::uuid(), 'baseRev' => 0, 'amount' => 25000, 'date' => '2026-12-10', 'time' => '18:30',
            'categoryKey' => 'groceries', 'categoryName' => 'Groceries', 'title' => 'Fresh Mart', 'note' => ''];
    }

    private function expenseId(int $user, string $txn): string
    {
        return hash('sha256', "$user:$txn");
    }

    public function test_create_needs_consent_and_is_limited(): void
    {
        $this->as('asha', 'POST', 'households', ['name' => 'Home'])->assertForbidden()->assertJsonPath('error.code', 'consent_required');
        $h = $this->home();
        $this->as('asha', 'GET', 'households')->assertOk()->assertJsonPath('data.0.role', 'owner')->assertJsonPath('data.0.memberCount', 1);
        $this->as('asha', 'GET', 'me')->assertJsonPath('data.households.0.id', $h);
        for ($i = 0; $i < 4; $i++) {
            $this->home();
        }
        $this->as('asha', 'POST', 'households', ['name' => 'Six', 'consentVersion' => 1])->assertStatus(409)->assertJsonPath('error.code', 'household_limit');
    }

    public function test_search_is_exact_private_and_limited(): void
    {
        $this->person('ravi');
        $this->as('asha', 'POST', 'users/search', ['username' => 'ravi'])->assertForbidden();   // runs no household yet
        $this->home();
        $this->as('asha', 'POST', 'users/search', ['username' => 'rav'])->assertOk()->assertExactJson(['data' => []]);
        $found = $this->as('asha', 'POST', 'users/search', ['username' => 'RAVI'])->assertOk()->json('data');
        $this->assertSame(['userRef', 'username', 'name'], array_keys($found));
        $this->as('ravi', 'PATCH', 'me', ['findable' => false])->assertOk();
        $this->as('asha', 'POST', 'users/search', ['username' => 'ravi'])->assertExactJson(['data' => []]);
        for ($i = 0; $i < 7; $i++) {
            $this->as('asha', 'POST', 'users/search', ['username' => 'nobody']);
        }
        $this->as('asha', 'POST', 'users/search', ['username' => 'nobody'])->assertStatus(429);
    }

    public function test_invitations_accept_decline_cancel_and_expire(): void
    {
        $h = $this->home();
        $first = $this->invite($h, 'asha', 'ravi');
        $this->as('asha', 'GET', "households/$h/invitations")->assertJsonCount(1, 'data')->assertJsonPath('data.0.inviteeUsername', 'ravi');
        $this->as('ravi', 'GET', 'invitations')->assertJsonPath('data.0.householdName', 'Home')->assertJsonPath('data.0.inviterName', 'Asha');
        $this->as('ravi', 'GET', 'notifications')->assertJsonPath('data.0.type', 'invitation_received')->assertJsonPath('meta.unreadCount', 1);

        // only the invitee can answer it
        $this->as('mani', 'POST', "invitations/$first/accept", ['consentVersion' => 1])->assertNotFound();
        $this->as('ravi', 'POST', "invitations/$first/accept", [])->assertForbidden()->assertJsonPath('error.code', 'consent_required');
        $this->as('ravi', 'POST', "invitations/$first/decline")->assertOk();
        $this->as('ravi', 'POST', "invitations/$first/accept", ['consentVersion' => 1])->assertStatus(410);

        $cancelled = $this->invite($h, 'asha', 'ravi');
        $this->as('asha', 'DELETE', "households/$h/invitations/$cancelled")->assertOk();
        $this->as('ravi', 'POST', "invitations/$cancelled/accept", ['consentVersion' => 1])->assertStatus(410);

        $expired = $this->invite($h, 'asha', 'ravi');
        DB::table('pp_invitations')->where('id', $expired)->update(['expires_at' => now()->subMinute()]);
        $this->as('ravi', 'POST', "invitations/$expired/accept", ['consentVersion' => 1])->assertStatus(410);

        $second = $this->invite($h, 'asha', 'ravi');
        $this->as('ravi', 'POST', "invitations/$second/decline")->assertOk();
        $ref = $this->as('asha', 'POST', 'users/search', ['username' => 'ravi'])->json('data.userRef');
        $this->as('asha', 'POST', "households/$h/invitations", ['userRef' => $ref, 'role' => 'member'])->assertStatus(429);
        $this->as('asha', 'POST', "households/$h/invitations", ['userRef' => $this->id('mani').'.9999999999.forged', 'role' => 'member'])->assertNotFound();
    }

    public function test_outsiders_see_nothing_and_roles_are_enforced(): void
    {
        $h = $this->home();
        $this->join($h, 'ravi');
        $this->join($h, 'devi', 'admin');
        $entry = $this->expenseId($this->id('asha'), 't1');
        $this->as('asha', 'PUT', "households/$h/expenses/$entry", $this->share())->assertOk();

        // S1: every household route is a 404 for an outsider
        foreach ([
            ['GET', "households/$h/changes", null], ['PATCH', "households/$h", ['name' => 'x']], ['DELETE', "households/$h", null],
            ['GET', "households/$h/invitations", null], ['PUT', "households/$h/expenses/$entry", $this->share()],
            ['DELETE', "households/$h/expenses/$entry", ['mutationId' => (string) Str::uuid(), 'baseRev' => 1]],
            ['PUT', "households/$h/budgets/b1", ['mutationId' => (string) Str::uuid(), 'baseRev' => 0, 'month' => '2026-12', 'categoryKey' => '', 'categoryName' => '', 'amount' => 5]],
            ['DELETE', "households/$h/members/{$this->id('ravi')}", null],
        ] as [$method, $path, $body]) {
            $this->as('mani', $method, $path, $body)->assertNotFound();
        }

        // S3: a member cannot remove another's entry, edit budgets or invite; an admin cannot manage admins or invite one
        $this->as('ravi', 'DELETE', "households/$h/expenses/$entry", ['mutationId' => (string) Str::uuid(), 'baseRev' => 1])->assertForbidden();
        $this->as('ravi', 'PUT', "households/$h/expenses/$entry", $this->share(['amount' => 1]))->assertForbidden();
        $this->as('ravi', 'PUT', "households/$h/budgets/b1", ['mutationId' => (string) Str::uuid(), 'baseRev' => 0, 'month' => '2026-12', 'categoryKey' => '', 'categoryName' => '', 'amount' => 5])->assertForbidden();
        $this->as('ravi', 'GET', "households/$h/invitations")->assertForbidden();
        $this->as('devi', 'PATCH', "households/$h/members/{$this->id('ravi')}", ['role' => 'admin'])->assertForbidden();
        $this->as('devi', 'DELETE', "households/$h")->assertForbidden();
        $this->as('asha', 'DELETE', "households/$h/members/{$this->id('asha')}")->assertStatus(409);
        $this->as('asha', 'DELETE', 'me', ['password' => self::PASSWORD])->assertStatus(409)->assertJsonPath('error.code', 'owner_of_households');

        $this->as('asha', 'PATCH', "households/$h/members/{$this->id('ravi')}", ['role' => 'admin'])->assertOk()->assertJsonPath('data.role', 'admin');
        $this->as('devi', 'DELETE', "households/$h/members/{$this->id('ravi')}")->assertForbidden();   // admin cannot remove an admin
        $this->as('asha', 'PATCH', "households/$h", ['ownerUserId' => $this->id('devi')])->assertOk()->assertJsonPath('data.role', 'admin');
        $this->as('devi', 'GET', 'households')->assertJsonPath('data.0.role', 'owner');
    }

    public function test_sharing_copies_only_listed_fields_and_never_duplicates(): void
    {
        $h = $this->home();
        $this->join($h, 'ravi');
        $entry = $this->expenseId($this->id('ravi'), 't1');
        $this->as('ravi', 'PUT', "households/$h/expenses/$entry", $this->share(['accountId' => 'acc1']))->assertStatus(422);
        $this->as('ravi', 'PUT', "households/$h/expenses/$entry", $this->share(['payerUserId' => $this->id('asha')]))->assertStatus(422);

        $body = $this->share();
        $first = $this->as('ravi', 'PUT', "households/$h/expenses/$entry", $body)->assertOk()->json('data');
        $this->assertSame(['id', 'payerUserId', 'amount', 'date', 'time', 'categoryKey', 'categoryName', 'title', 'note', 'status', 'rev', 'updatedAt'], array_keys($first));
        $this->assertSame($this->id('ravi'), $first['payerUserId']);
        $this->as('ravi', 'PUT', "households/$h/expenses/$entry", $body)->assertOk()->assertJsonPath('data.rev', $first['rev']);        // resent
        $this->as('ravi', 'PUT', "households/$h/expenses/$entry", $this->share())->assertOk()->assertJsonPath('data.rev', $first['rev']);   // a second phone
        $this->assertSame(1, DB::table('pp_shared_expenses')->count());

        $this->as('ravi', 'PUT', "households/$h/expenses/$entry", $this->share(['amount' => 100]))->assertStatus(409)->assertJsonPath('error.details.current.rev', $first['rev']);
        $next = $this->as('ravi', 'PUT', "households/$h/expenses/$entry", $this->share(['amount' => 100, 'baseRev' => $first['rev']]))->assertOk()->json('data.rev');
        $gone = $this->as('ravi', 'DELETE', "households/$h/expenses/$entry", ['mutationId' => (string) Str::uuid(), 'baseRev' => $next])->assertOk()->assertJsonPath('data.status', 'removed')->json('data.rev');
        $this->as('ravi', 'PUT', "households/$h/expenses/$entry", $this->share(['baseRev' => $gone]))->assertOk()->assertJsonPath('data.status', 'active');
        $this->assertSame(0, DB::table('pp_transactions')->count(), 'sharing creates no personal record');
    }

    public function test_admin_removal_is_permanent(): void
    {
        $h = $this->home();
        $this->join($h, 'ravi');
        $entry = $this->expenseId($this->id('ravi'), 't1');
        $rev = $this->as('ravi', 'PUT', "households/$h/expenses/$entry", $this->share())->json('data.rev');
        $this->as('asha', 'DELETE', "households/$h/expenses/$entry", ['mutationId' => (string) Str::uuid(), 'baseRev' => 0])->assertOk()->assertJsonPath('data.status', 'removed_by_admin');
        $this->as('ravi', 'GET', 'notifications')->assertJsonFragment(['type' => 'expense_removed_by_admin']);
        foreach ([0, $rev, $rev + 1] as $base) {
            $this->as('ravi', 'PUT', "households/$h/expenses/$entry", $this->share(['baseRev' => $base]))->assertStatus(409)->assertJsonPath('error.code', 'removed_by_admin');
        }
        $this->as('ravi', 'DELETE', "households/$h/expenses/$entry", ['mutationId' => (string) Str::uuid(), 'baseRev' => $rev])->assertOk()->assertJsonPath('data.status', 'removed_by_admin');
    }

    public function test_budgets_and_the_change_feed(): void
    {
        $h = $this->home();
        $budget = fn (array $over = []) => $over + ['mutationId' => (string) Str::uuid(), 'baseRev' => 0, 'month' => '2026-12', 'categoryKey' => '', 'categoryName' => '', 'amount' => 500000];
        $rev = $this->as('asha', 'PUT', "households/$h/budgets/b1", $budget())->assertOk()->json('data.rev');
        $this->as('asha', 'PUT', "households/$h/budgets/b2", $budget())->assertStatus(409)->assertJsonPath('error.code', 'duplicate_budget');
        $this->as('asha', 'PUT', "households/$h/budgets/b1", $budget(['amount' => 1]))->assertStatus(409)->assertJsonPath('error.code', 'conflict');
        $this->as('asha', 'PUT', "households/$h/budgets/b1", $budget(['amount' => 600000, 'baseRev' => $rev]))->assertOk();

        $all = $this->as('asha', 'GET', "households/$h/changes?since=0")->assertOk()->json();
        $this->assertCount(1, $all['data']['members']);
        $this->assertSame(600000, $all['data']['budgets'][0]['amount']);
        $head = $all['meta']['headRev'];
        $this->as('asha', 'DELETE', "households/$h/budgets/b1", ['mutationId' => (string) Str::uuid(), 'baseRev' => $head])->assertOk();
        $this->as('asha', 'GET', "households/$h/changes?since=$head")->assertJsonPath('data.budgets.0.deleted', true)->assertJsonCount(0, 'data.members');
        $this->as('asha', 'GET', "households/$h/changes?since=999")->assertStatus(409)->assertJsonPath('error.code', 'cursor_ahead');
    }

    public function test_leaving_removal_and_deletion(): void
    {
        $h = $this->home();
        foreach (['ravi', 'mani', 'devi'] as $name) {
            $this->join($h, $name);
            $this->as($name, 'PUT', "households/$h/expenses/".$this->expenseId($this->id($name), 't1'), $this->share())->assertOk();
        }
        $status = fn (string $name) => DB::table('pp_shared_expenses')->where('payer_user_id', $this->id($name))->value('status');

        $this->as('ravi', 'DELETE', "households/$h/members/{$this->id('ravi')}?expenses=keep")->assertOk();
        $this->assertSame('active', $status('ravi'));
        $this->as('mani', 'DELETE', "households/$h/members/{$this->id('mani')}?expenses=remove")->assertOk();
        $this->assertSame('removed', $status('mani'));
        $this->as('ravi', 'GET', "households/$h/changes")->assertNotFound();
        $this->as('ravi', 'PUT', "households/$h/expenses/".$this->expenseId($this->id('ravi'), 't2'), $this->share())->assertNotFound();   // S4
        $this->assertNotNull(collect($this->as('asha', 'GET', "households/$h/changes")->json('data.members'))->firstWhere('userId', $this->id('ravi'))['leftAt']);

        // deleting an account blanks what that person shared
        $this->as('devi', 'DELETE', 'me', ['password' => self::PASSWORD])->assertOk();
        $row = DB::table('pp_shared_expenses')->where('title', '')->first();
        $this->assertSame(['removed', 0], [$row->status, (int) $row->amount]);

        $this->join($h, 'ravi');   // may be invited back
        $this->as('asha', 'DELETE', "households/$h")->assertOk();
        $this->as('ravi', 'GET', "households/$h/changes")->assertStatus(410)->assertJsonPath('error.code', 'household_deleted');
        $this->as('ravi', 'GET', 'households')->assertJsonCount(0, 'data');
        $this->assertSame(0, DB::table('pp_shared_expenses')->count());
        $last = $this->as('ravi', 'GET', 'notifications')->json('meta.lastId');
        $this->as('ravi', 'POST', 'notifications/read', ['upToId' => $last])->assertJsonPath('data.unreadCount', 0);
    }
}
