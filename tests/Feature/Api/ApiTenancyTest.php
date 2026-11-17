<?php

namespace Tests\Feature\Api;

use App\Models\Appointment;
use App\Models\Patient;
use App\Support\CurrentBranch;

/** Phase 10: one clinic never reaches another's records, a branch never reaches another branch's, and read-only clinics cannot save. */
class ApiTenancyTest extends ApiTestCase
{
    private array $mine;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mine = $this->records('Alpha');
    }

    /** Every show endpoint for a set of records. @return array<string, string> label => uri */
    private function showUris(array $r): array
    {
        return [
            'patient' => "/patients/{$r['patient']->id}", 'appointment' => "/appointments/{$r['appointment']->id}", 'visit' => "/visits/{$r['visit']->id}",
            'invoice' => "/invoices/{$r['invoice']->id}", 'payment' => "/payments/{$r['payment']->id}", 'plan' => "/treatment-plans/{$r['plan']->id}",
        ];
    }

    private function listUris(): array
    {
        return ['/patients', '/appointments', '/visits', '/invoices', '/payments', '/treatment-plans', '/doctors'];
    }

    // ═══ another clinic ═══

    public function test_every_record_of_another_clinic_is_a_404_for_every_role(): void
    {
        $beta = $this->otherClinic();

        foreach ([$this->admin, $this->rita, $this->doctorUser] as $who) {
            foreach ($this->showUris($beta) as $label => $uri) {
                $this->api('GET', $uri, [], $who)->assertNotFound("{$who->name} reached Beta's {$label}");
            }
        }
        // and the other way round
        foreach ($this->showUris($this->mine) as $label => $uri) {
            $this->api('GET', $uri, [], $beta['admin'])->assertNotFound("Beta's admin reached Alpha's {$label}");
        }
    }

    public function test_lists_and_filters_never_contain_another_clinics_records(): void
    {
        $beta = $this->otherClinic();
        $needles = ['Patient Beta', 'Dr Beta', 'Svc Beta', 'Beta plan', 'Beta pain', (string) $beta['patient']->phone];   // numbers like INV-2026-00001 restart in each clinic, so names are the proof

        foreach ($this->listUris() as $uri) {
            $body = $this->api('GET', $uri, [], $this->admin)->assertOk()->getContent();
            foreach ($needles as $n) {
                $this->assertStringNotContainsString($n, $body, "{$uri} leaked {$n}");
            }
        }

        // asking for Beta's ids through filters finds nothing, and says nothing
        $this->api('GET', '/appointments', ['patient_id' => $beta['patient']->id, 'doctor_id' => $beta['doctor']->id], $this->admin)->assertOk()->assertJsonCount(0, 'data');
        $this->api('GET', '/invoices', ['patient_id' => $beta['patient']->id], $this->admin)->assertOk()->assertJsonCount(0, 'data');
        $this->api('GET', '/payments', ['invoice_id' => $beta['invoice']->id], $this->admin)->assertOk()->assertJsonCount(0, 'data');
        $this->api('GET', '/visits', ['patient_id' => $beta['patient']->id], $this->admin)->assertOk()->assertJsonCount(0, 'data');
        $this->api('GET', '/treatment-plans', ['patient_id' => $beta['patient']->id], $this->admin)->assertOk()->assertJsonCount(0, 'data');
        $this->api('GET', '/patients', ['search' => 'Beta'], $this->admin)->assertOk()->assertJsonCount(0, 'data');
        $this->api('GET', '/dashboard/summary', [], $this->admin)->assertOk();
    }

    public function test_the_dashboard_counts_only_this_clinic(): void
    {
        $before = collect($this->api('GET', '/dashboard/summary', [], $this->admin)->json('data.cards'))->keyBy('key');
        $this->otherClinic();
        $after = collect($this->api('GET', '/dashboard/summary', [], $this->admin)->json('data.cards'))->keyBy('key');

        $this->assertSame($before['billed']['value'], $after['billed']['value']);
        $this->assertSame($before['collected']['value'], $after['collected']['value']);
        $this->assertSame($before['outstanding']['value'], $after['outstanding']['value']);
        $this->assertSame('500.00', $after['billed']['value']);
    }

    public function test_another_clinics_ids_are_refused_when_booking(): void
    {
        $beta = $this->otherClinic();
        $base = ['appointment_date' => today()->addDays(3)->toDateString(), 'appointment_time' => '15:00', 'duration_minutes' => 15];

        $this->api('POST', '/appointments', $base + ['patient_id' => $beta['patient']->id, 'doctor_id' => $this->mine['doctor']->id], $this->rita)
            ->assertStatus(422)->assertJsonValidationErrors(['patient_id']);
        $this->api('POST', '/appointments', $base + ['patient_id' => $this->mine['patient']->id, 'doctor_id' => $beta['doctor']->id], $this->rita)
            ->assertStatus(422)->assertJsonValidationErrors(['doctor_id']);
        $this->assertSame(0, Appointment::withoutGlobalScopes()->where('appointment_date', today()->addDays(3)->toDateString())->count());

        $this->api('GET', '/dashboard/summary', ['doctor_id' => $beta['doctor']->id], $this->admin)->assertStatus(422)->assertJsonValidationErrors(['doctor_id']);
    }

    public function test_a_branch_header_cannot_reach_another_clinics_branch(): void
    {
        $beta = $this->otherClinic();

        $this->api('GET', '/patients', [], $this->admin, ['X-Branch' => (string) $beta['branch']->id])->assertForbidden();
        $this->api('GET', '/patients', ['branch' => $beta['branch']->id], $this->admin)->assertForbidden();
        $this->api('GET', '/patients', [], $beta['admin'], ['X-Branch' => (string) $this->main->id])->assertForbidden();
    }

    public function test_a_new_booking_lands_in_this_clinic_and_branch_only(): void
    {
        $this->otherClinic();
        $id = $this->api('POST', '/appointments', ['patient_id' => $this->mine['patient']->id, 'doctor_id' => $this->mine['doctor']->id, 'appointment_date' => today()->addDays(4)->toDateString(), 'appointment_time' => '12:00', 'duration_minutes' => 15], $this->rita)
            ->assertCreated()->json('data.id');

        $row = Appointment::withoutGlobalScopes()->findOrFail($id);
        $this->assertSame($this->org->id, $row->organization_id);
        $this->assertSame($this->main->id, $row->branch_id);
    }

    // ═══ another branch of the same clinic ═══

    public function test_a_front_desk_login_cannot_pick_a_branch_it_is_not_assigned_to(): void
    {
        $north = $this->northBranch();

        $this->api('GET', '/patients', [], $this->rita, ['X-Branch' => (string) $north['branch']->id])->assertForbidden();
        $this->api('GET', '/patients', ['branch' => $north['branch']->id], $this->rita)->assertForbidden();
        $this->api('GET', '/patients', [], $this->rita, ['X-Branch' => 'all'])->assertForbidden();   // one branch only: no "all"
        $this->api('GET', '/patients', [], $this->rita, ['X-Branch' => '999'])->assertForbidden();
        $this->api('GET', '/patients', [], $this->rita, ['X-Branch' => 'abc'])->assertStatus(422)->assertJsonValidationErrors(['branch']);
        $this->api('GET', '/patients', [], $this->rita, ['X-Branch' => '-1'])->assertStatus(422);
    }

    public function test_a_branch_assigned_login_never_sees_another_branchs_records(): void
    {
        $north = $this->northBranch();

        foreach ([$this->rita, $this->doctorUser] as $who) {
            foreach ($this->showUris($north) as $label => $uri) {
                $this->api('GET', $uri, [], $who)->assertNotFound("{$who->name} reached North's {$label}");
            }
        }
        foreach ($this->listUris() as $uri) {
            $body = $this->api('GET', $uri, [], $this->rita)->assertOk()->getContent();
            $this->assertStringNotContainsString('Patient North', $body, $uri);
        }
    }

    public function test_the_admin_works_in_one_branch_at_a_time_or_in_all(): void
    {
        $north = $this->northBranch();
        $nb = (string) $north['branch']->id;

        // default = home (oldest) branch
        $this->api('GET', '/auth/me', [], $this->admin)->assertJsonPath('data.current_branch.id', $this->main->id);
        $this->assertSame(['Asha Verma', 'Patient Alpha'], collect($this->api('GET', '/patients', ['sort' => 'asc'], $this->admin)->json('data'))->pluck('name')->all());

        // in North: only North's records; Main's are 404
        $this->api('GET', '/auth/me', [], $this->admin, ['X-Branch' => $nb])->assertJsonPath('data.current_branch.id', $north['branch']->id);
        $this->assertSame(['Patient North'], collect($this->api('GET', '/patients', [], $this->admin, ['X-Branch' => $nb])->json('data'))->pluck('name')->all());
        foreach ($this->showUris($north) as $label => $uri) {
            $this->api('GET', $uri, [], $this->admin, ['X-Branch' => $nb])->assertOk();
        }
        foreach ($this->showUris($this->mine) as $label => $uri) {
            $this->api('GET', $uri, [], $this->admin, ['X-Branch' => $nb])->assertNotFound("Main's {$label} from North");
        }
        $this->api('GET', '/dashboard/summary', [], $this->admin, ['X-Branch' => $nb])->assertOk()->assertJsonPath('data.cards.0.value', '500.00');

        // the query parameter works the same as the header
        $this->api('GET', "/patients/{$this->mine['patient']->id}", ['branch' => $nb], $this->admin)->assertNotFound();

        // all branches: both
        $all = $this->api('GET', '/patients', [], $this->admin, ['X-Branch' => 'all'])->assertOk();
        $this->assertSame(3, $all->json('meta.total'));
        $this->api('GET', '/auth/me', [], $this->admin, ['X-Branch' => 'ALL'])->assertJsonPath('data.current_branch', 'all');
        $this->api('GET', "/patients/{$north['patient']->id}", [], $this->admin, ['X-Branch' => 'all'])->assertOk();
        $this->assertSame('1000.00', collect($this->api('GET', '/dashboard/summary', [], $this->admin, ['X-Branch' => 'all'])->json('data.cards'))->firstWhere('key', 'billed')['value']);
    }

    public function test_booking_goes_to_the_chosen_branch_and_all_branches_cannot_book(): void
    {
        $north = $this->northBranch();
        $body = fn ($r, $time) => ['patient_id' => $r['patient']->id, 'doctor_id' => $r['doctor']->id, 'appointment_date' => today()->addDays(5)->toDateString(), 'appointment_time' => $time, 'duration_minutes' => 15];
        $nb = (string) $north['branch']->id;

        $id = $this->api('POST', '/appointments', $body($north, '11:00'), $this->admin, ['X-Branch' => $nb])->assertCreated()->assertJsonPath('data.branch.id', $north['branch']->id)->json('data.id');
        $this->assertSame($north['branch']->id, Appointment::withoutGlobalScopes()->findOrFail($id)->branch_id);

        // a patient of Main cannot be booked while working in North (the web form has the same rule)
        $this->api('POST', '/appointments', $body($this->mine, '11:30'), $this->admin, ['X-Branch' => $nb])->assertStatus(422)->assertJsonValidationErrors(['patient_id']);
        $this->api('POST', '/appointments', $body($north, '12:00'), $this->admin)->assertStatus(422)->assertJsonValidationErrors(['patient_id']);   // home branch is Main

        // "all branches" has no single place to book in
        $this->api('POST', '/appointments', $body($this->mine, '12:30'), $this->admin, ['X-Branch' => 'all'])->assertStatus(422)->assertJsonValidationErrors(['branch']);
    }

    public function test_a_doctor_with_two_branches_still_only_sees_their_own_patients_in_each(): void
    {
        $north = $this->northBranch();
        $this->doctorUser->branches()->syncWithoutDetaching([$north['branch']->id]);
        $nb = (string) $north['branch']->id;

        // in North, Dr. Rao has treated nobody yet
        $this->api('GET', '/patients', [], $this->doctorUser, ['X-Branch' => $nb])->assertOk()->assertJsonCount(0, 'data');
        $this->api('GET', "/patients/{$north['patient']->id}", [], $this->doctorUser, ['X-Branch' => $nb])->assertForbidden();
        $this->api('GET', "/patients/{$this->patient->id}", [], $this->doctorUser, ['X-Branch' => $nb])->assertNotFound();   // Main's patient, North's view
    }

    public function test_the_branch_does_not_leak_into_the_next_request(): void
    {
        $north = $this->northBranch();
        $this->api('GET', '/patients', [], $this->admin, ['X-Branch' => (string) $north['branch']->id])->assertOk();
        $this->assertFalse(app(CurrentBranch::class)->resolved(), 'the branch is cleared after the response');
        $this->assertSame(1, Patient::query()->whereKey($this->patient->id)->count());
    }

    // ═══ subscription read-only ═══

    public function test_a_read_only_clinic_can_read_but_not_book(): void
    {
        $plain = $this->tokenFor($this->rita);
        $this->org->forceFill(['paid_until' => today()->subDays(30), 'grace_days' => 7])->save();
        $this->assertSame('readonly', $this->org->fresh()->subscriptionState());
        $booking = ['patient_id' => $this->patient->id, 'doctor_id' => $this->rao->id, 'appointment_date' => today()->addDays(3)->toDateString(), 'appointment_time' => '15:00', 'duration_minutes' => 15];
        $before = Appointment::query()->count();

        $this->api('POST', '/appointments', $booking, $plain)->assertStatus(402)->assertJsonStructure(['message']);
        $this->assertSame($before, Appointment::query()->count());

        foreach ($this->listUris() as $uri) {
            $this->api('GET', $uri, [], $plain)->assertOk();
        }
        $this->api('GET', '/auth/me', [], $plain)->assertOk()->assertJsonPath('data.subscription.read_only', true)->assertJsonPath('data.subscription.state', 'readonly');
        $this->api('POST', '/auth/logout', [], $plain)->assertOk();   // signing out is always possible

        // renewing makes saving work again
        $this->org->forceFill(['paid_until' => today()->addMonth()])->save();
        $this->api('POST', '/appointments', $booking, $this->rita)->assertCreated();
    }

    public function test_the_grace_period_is_not_read_only(): void
    {
        $this->org->forceFill(['paid_until' => today()->subDays(3), 'grace_days' => 7])->save();
        $this->api('POST', '/appointments', ['patient_id' => $this->mine['patient']->id, 'doctor_id' => $this->mine['doctor']->id, 'appointment_date' => today()->addDays(3)->toDateString(), 'appointment_time' => '15:00', 'duration_minutes' => 15], $this->rita)->assertCreated();
    }
}
