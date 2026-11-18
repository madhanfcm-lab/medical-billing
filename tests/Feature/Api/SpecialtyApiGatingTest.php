<?php

namespace Tests\Feature\Api;

use Illuminate\Support\Facades\DB;

/** PLAN 5.1 for the REST API: a hidden Dental module answers the JSON 404 envelope, never an HTML page and never data. */
class SpecialtyApiGatingTest extends ApiTestCase
{
    private function state(string $state, ?string $primary, array $enabled): void
    {
        DB::table('organization_specialties')->where('organization_id', $this->org->id)->delete();
        DB::table('organizations')->where('id', $this->org->id)->update(['specialty_state' => $state, 'primary_specialty' => $primary]);
        foreach ($enabled as $specialty => $on) {
            DB::table('organization_specialties')->insert(['organization_id' => $this->org->id, 'specialty' => $specialty, 'is_enabled' => $on, 'source' => 'manual', 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function test_treatment_plans_stay_reachable_while_unconfigured_or_pending_review(): void
    {
        foreach ([['unconfigured', null, []], ['pending_review', 'general_medicine', ['general_medicine' => true, 'dental' => true]], ['pending_review', 'general_medicine', ['general_medicine' => true]]] as [$state, $primary, $rows]) {
            $this->state($state, $primary, $rows);
            foreach ([$this->admin, $this->rita] as $who) {
                $this->api('GET', '/treatment-plans', [], $who)->assertOk();
            }
        }
    }

    public function test_treatment_plans_are_reachable_when_dental_is_confirmed(): void
    {
        $this->state('confirmed', 'dental', ['dental' => true]);
        $this->api('GET', '/treatment-plans', [], $this->admin)->assertOk();
    }

    public function test_treatment_plans_answer_json_404_when_dental_was_confirmed_off(): void
    {
        $this->state('confirmed', 'general_medicine', ['general_medicine' => true]);

        foreach ([$this->admin, $this->rita, $this->doctorUser] as $who) {
            $this->api('GET', '/treatment-plans', [], $who)->assertNotFound()->assertJsonPath('message', 'Not found.')->assertHeader('Content-Type', 'application/json');
            $this->api('GET', '/treatment-plans/1', [], $who)->assertNotFound()->assertJsonPath('message', 'Not found.');
        }
        // the rest of the API is untouched
        $this->api('GET', '/patients', [], $this->admin)->assertOk();
        $this->api('GET', '/invoices', [], $this->admin)->assertOk();
    }

    public function test_a_disabled_dental_row_hides_the_endpoint_too(): void
    {
        $this->state('confirmed', 'general_medicine', ['general_medicine' => true, 'dental' => false]);
        $this->api('GET', '/treatment-plans', [], $this->admin)->assertNotFound();
    }
}
