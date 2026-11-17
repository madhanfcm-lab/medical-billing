<?php

namespace Tests\Feature\Api;

use App\Models\Branch;
use App\Models\Doctor;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\Service;
use App\Models\User;
use App\Models\Visit;
use App\Services\ApiTokenService;
use App\Services\AppointmentService;
use App\Services\DentalPlanService;
use App\Services\InvoiceService;
use App\Services\PaymentService;
use App\Support\CurrentBranch;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Shared set-up for the API tests: a clinic with admin, receptionist and doctor, and helpers to call the API with a bearer token. */
abstract class ApiTestCase extends TestCase
{
    use RefreshDatabase;

    protected Branch $main;

    protected Organization $org;

    protected User $admin;

    protected User $rita;

    protected User $doctorUser;

    protected User $otherDoctorUser;

    protected Doctor $rao;

    protected Doctor $iyer;

    protected Patient $patient;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(today()->setTime(8, 0));
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->main = Branch::main();
        $this->org = Organization::findOrFail($this->main->organization_id);
        $this->admin = User::factory()->create(['name' => 'Admin'])->assignRole('admin');
        $this->rita = User::factory()->create(['name' => 'Rita'])->assignRole('receptionist');
        $this->doctorUser = User::factory()->create(['name' => 'Doc Rao'])->assignRole('doctor');
        $this->otherDoctorUser = User::factory()->create(['name' => 'Doc Iyer'])->assignRole('doctor');
        $this->rao = Doctor::factory()->create(['name' => 'Dr. Rao', 'user_id' => $this->doctorUser->id, 'consultation_fee' => 0]);
        $this->iyer = Doctor::factory()->create(['name' => 'Dr. Iyer', 'user_id' => $this->otherDoctorUser->id, 'consultation_fee' => 0]);
        $this->patient = Patient::factory()->create(['name' => 'Asha Verma', 'phone' => '9876543210']);
        Visit::factory()->create(['patient_id' => $this->patient->id, 'doctor_id' => $this->rao->id]);   // Dr. Rao has treated her
    }

    /** A fresh bearer token for a person (as if they had signed in). */
    protected function tokenFor(User $user, ?array $abilities = null): string
    {
        return app(ApiTokenService::class)->issue($user, 'test device', $abilities)[1];
    }

    /** Call the API as a person (or with a raw token, or with none). */
    protected function api(string $method, string $uri, array $data = [], User|string|null $as = null, array $headers = []): TestResponse
    {
        $this->defaultHeaders = [];   // the test client keeps headers between calls; every call here starts clean
        $token = $as instanceof User ? $this->tokenFor($as) : $as;
        if ($token !== null) {
            $headers['Authorization'] = 'Bearer '.$token;
        }

        $base = isset($headers['Host']) ? 'http://'.$headers['Host'] : '';   // the test client takes the host from the URL, not from a header
        unset($headers['Host']);

        if ($method === 'GET' && $data !== []) {   // a GET carries its filters in the query string, as a real client does
            $uri .= '?'.http_build_query($data);
            $data = [];
        }

        return $this->withHeaders($headers)->json($method, $base.'/api/v1'.$uri, $data);
    }

    protected function in(Branch $branch, callable $do): mixed
    {
        $current = app(CurrentBranch::class);
        $current->set($branch, $branch);
        try {
            return $do();
        } finally {
            $current->clear();
        }
    }

    /** A second clinic with its own branch, admin, doctor, patient, visit, invoice with a payment and an appointment. @return array<string, mixed> */
    protected function otherClinic(): array
    {
        $org = Organization::create(['name' => 'Beta Clinic', 'max_branches' => 2, 'is_active' => true]);
        $branch = new Branch(['name' => 'Beta Main', 'code' => 'BET', 'is_active' => true]);
        $branch->organization_id = $org->id;
        $branch->save();
        $admin = User::factory()->create(['name' => 'Beta Admin', 'organization_id' => $org->id])->assignRole('admin');
        $admin->branches()->sync([$branch->id]);

        return ['org' => $org, 'branch' => $branch, 'admin' => $admin] + $this->in($branch, fn () => $this->records('Beta'));
    }

    /** A second branch of the main clinic, with its own records. @return array<string, mixed> */
    protected function northBranch(): array
    {
        $branch = Branch::create(['name' => 'North Branch', 'code' => 'NOR', 'is_active' => true]);

        return ['branch' => $branch] + $this->in($branch, fn () => $this->records('North'));
    }

    /** One of everything in whatever branch is current. @return array<string, mixed> */
    protected function records(string $tag): array
    {
        $doctor = Doctor::factory()->create(['name' => "Dr {$tag}", 'consultation_fee' => 0]);
        $service = Service::factory()->create(['name' => "Svc {$tag}", 'default_price' => 500, 'gst_percent' => 0]);
        $patient = Patient::factory()->create(['name' => "Patient {$tag}", 'phone' => '98'.random_int(10000000, 99999999)]);
        $visit = Visit::factory()->create(['patient_id' => $patient->id, 'doctor_id' => $doctor->id, 'chief_complaint' => "{$tag} pain"]);
        $invoice = app(InvoiceService::class)->create([
            'patient_id' => $patient->id, 'doctor_id' => $doctor->id, 'invoice_date' => today()->toDateString(),
            'items' => [['service_id' => $service->id, 'quantity' => 1, 'unit_price' => 500, 'discount_amount' => 0, 'gst_percent' => 0]], 'pay_amount' => 0,
        ]);
        $payment = app(PaymentService::class)->collectForInvoice($invoice, ['amount' => '200.00', 'mode' => 'cash']);
        $appointment = app(AppointmentService::class)->book(['patient_id' => $patient->id, 'doctor_id' => $doctor->id, 'appointment_date' => today()->addDay()->toDateString(), 'appointment_time' => '10:00', 'duration_minutes' => 15]);
        $plan = app(DentalPlanService::class)->create($patient, [
            'title' => "{$tag} plan", 'doctor_id' => $doctor->id,
            'items' => [['service_id' => $service->id, 'description' => 'Filling', 'teeth' => ['16'], 'priority' => 'normal', 'estimated_price' => '500.00', 'discount_amount' => 0]],
        ]);

        return compact('doctor', 'service', 'patient', 'visit', 'invoice', 'payment', 'appointment', 'plan');
    }

    /** Every key name anywhere in a decoded JSON structure. @return list<string> */
    protected function keysIn(mixed $json): array
    {
        $keys = [];
        if (is_array($json)) {
            foreach ($json as $k => $v) {
                if (is_string($k)) {
                    $keys[] = $k;
                }
                $keys = array_merge($keys, $this->keysIn($v));
            }
        }

        return $keys;
    }

    protected function assertNoInternalColumns(TestResponse $response): void
    {
        $forbidden = ['organization_id', 'created_by', 'updated_by', 'branch_id', 'password', 'remember_token', 'token', 'batch_ref', 'deleted_at', 'email_verified_at', 'is_super_admin', 'patient_id', 'invoice_id', 'user_id', 'service_id', 'dental_plan_id'];
        $found = array_intersect($forbidden, $this->keysIn($response->json()));
        $this->assertSame([], array_values($found), 'internal columns leaked: '.implode(', ', $found));
    }
}
