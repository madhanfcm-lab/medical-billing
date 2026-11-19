<?php

namespace Tests\Feature;

use App\Mail\SubscriptionPaymentReceived;
use App\Models\ActivityLog;
use App\Models\Attendance;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\Organization;
use App\Models\OrganizationPayment;
use App\Models\Setting;
use App\Models\SubscriptionOrder;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/** Cash and online payments, invoices, support sign-in, a web address per clinic, and e-mail confirmation. */
class PlatformExtrasTest extends TestCase
{
    use RefreshDatabase;

    private Organization $alpha;

    private Organization $beta;

    private User $adminA;

    private User $adminB;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        Mail::fake();

        [$this->alpha, $this->adminA] = $this->clinic('Alpha Clinic', 'alpha');
        [$this->beta, $this->adminB] = $this->clinic('Beta Clinic', 'beta');

        $this->owner = new User(['name' => 'Owner', 'email' => 'owner@platform.test', 'password' => 'secret123', 'is_active' => true]);
        $this->owner->is_super_admin = true;
        $this->owner->email_verified_at = now();
        $this->owner->save();
    }

    /** @return array{0: Organization, 1: User} */
    private function clinic(string $name, string $sub): array
    {
        $org = Organization::create(['name' => $name, 'max_branches' => 2, 'is_active' => true, 'price_per_branch' => 1000, 'subdomain' => $sub]);
        $branch = new Branch(['name' => "{$name} Main", 'code' => 'MAIN', 'is_active' => true]);
        $branch->organization_id = $org->id;
        $branch->save();
        $admin = User::factory()->create(['organization_id' => $org->id, 'name' => "{$name} Admin"])->assignRole('admin');
        $admin->branches()->attach($branch->id);
        Setting::setMany(['hospital_name' => $name], $org->id);

        return [$org, $admin];
    }

    private function record(Organization $org, array $over = [])
    {
        return $this->actingAs($this->owner)->post("/platform/organizations/{$org->id}/payments", array_merge(['amount' => '2000', 'paid_on' => today()->toDateString(), 'mode' => 'cash', 'months' => 1], $over));
    }

    // ═══ cash (and every other way) + invoices ═══

    public function test_every_way_of_paying_including_cash_can_be_recorded(): void
    {
        foreach (['cash', 'upi', 'card', 'bank_transfer', 'cheque'] as $mode) {
            $this->record($this->alpha, ['mode' => $mode, 'reference' => $mode === 'cash' ? null : 'REF-'.$mode])->assertSessionHasNoErrors();
        }

        $this->assertSame(['cash', 'upi', 'card', 'bank_transfer', 'cheque'], OrganizationPayment::orderBy('id')->pluck('mode')->all());
        $this->get("/platform/organizations/{$this->alpha->id}/edit")->assertOk()->assertSee('Cash')->assertSee('Bank Transfer')->assertSee('Cheque');
        $this->record($this->alpha, ['mode' => 'online'])->assertSessionHasErrors('mode');   // "online" is only ever set by the gateway
    }

    public function test_each_payment_gets_the_next_invoice_number_across_all_customers(): void
    {
        $this->record($this->alpha);
        $this->record($this->beta);
        $this->record($this->alpha);

        $this->assertSame(['SUB-'.now()->year.'-00001', 'SUB-'.now()->year.'-00002', 'SUB-'.now()->year.'-00003'], OrganizationPayment::orderBy('id')->pluck('invoice_number')->all());
    }

    public function test_the_invoice_shows_the_period_and_who_paid_how(): void
    {
        config(['clinic.platform.name' => 'Seller Pvt Ltd', 'clinic.platform.gstin' => '27SELLER1234F1Z5']);
        Setting::setMany(['hospital_address' => '12 Clinic Road', 'hospital_gstin' => '27ABCDE1234F1Z5'], $this->alpha->id);
        $this->record($this->alpha, ['months' => 3, 'amount' => '6000']);
        $payment = OrganizationPayment::firstOrFail();

        $this->actingAs($this->owner)->get("/subscription-invoices/{$payment->id}")->assertOk()
            ->assertSee('Seller Pvt Ltd')->assertSee('27SELLER1234F1Z5')->assertSee($payment->invoice_number)->assertSee('Alpha Clinic')->assertSee('12 Clinic Road')
            ->assertSee('3 months')->assertSee(format_date($payment->new_paid_until))->assertSee('Received by Cash')->assertSee('₹6,000.00')->assertDontSee('GST @');
    }

    public function test_gst_is_split_out_when_it_applies(): void
    {
        config(['clinic.platform.gst_percent' => 18]);
        $this->record($this->alpha, ['amount' => '1180']);
        $payment = OrganizationPayment::firstOrFail();

        $this->assertSame('1000.00', $payment->taxable_amount);
        $this->assertSame('180.00', $payment->gst_amount);
        $this->actingAs($this->owner)->get("/subscription-invoices/{$payment->id}")->assertSee('GST @ 18%')->assertSee('₹1,000.00')->assertSee('₹180.00')->assertSee('₹1,180.00');
    }

    public function test_who_may_open_an_invoice(): void
    {
        $this->record($this->alpha);
        $this->record($this->beta);
        [$alphaInvoice, $betaInvoice] = OrganizationPayment::orderBy('id')->get();

        $this->actingAs($this->adminA)->get("/subscription-invoices/{$alphaInvoice->id}")->assertOk();                 // their own
        $this->get("/subscription-invoices/{$alphaInvoice->id}/pdf")->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->get("/subscription-invoices/{$betaInvoice->id}")->assertForbidden();                                      // someone else's
        $this->get("/subscription-invoices/{$betaInvoice->id}/pdf")->assertForbidden();
        $receptionist = User::factory()->create(['organization_id' => $this->alpha->id])->assignRole('receptionist');
        $this->actingAs($receptionist)->get("/subscription-invoices/{$alphaInvoice->id}")->assertForbidden();           // not an admin
        $this->actingAs($this->owner)->get("/subscription-invoices/{$betaInvoice->id}")->assertOk();                    // you see all
        auth()->logout();
        $this->get("/subscription-invoices/{$alphaInvoice->id}")->assertRedirect('/login');
    }

    public function test_the_invoice_is_e_mailed_to_the_clinic_admin_and_a_mail_fault_does_not_lose_the_payment(): void
    {
        $this->record($this->alpha);
        Mail::assertSent(SubscriptionPaymentReceived::class, fn ($mail) => $mail->hasTo($this->adminA->email) && $mail->payment->invoice_number === 'SUB-'.now()->year.'-00001');

        Mail::shouldReceive('to')->andThrow(new \RuntimeException('smtp is down'));
        $this->record($this->beta)->assertSessionHasNoErrors();
        $this->assertSame(1, OrganizationPayment::where('organization_id', $this->beta->id)->count());
        $this->assertNotNull($this->beta->fresh()->paid_until);
    }

    // ═══ the clinic's own subscription page ═══

    public function test_the_clinic_admin_sees_the_plan_how_to_pay_and_their_invoices(): void
    {
        config(['clinic.platform.payment_instructions' => "UPI: pay@bank\nCash at our office", 'clinic.support_contact' => '98765 43210']);
        $this->record($this->alpha, ['months' => 2, 'amount' => '4000']);

        $page = $this->actingAs($this->adminA)->get('/subscription')->assertOk();
        $page->assertSee('Your plan')->assertSee('Paid up')->assertSee('₹2,000.00')->assertSee('UPI: pay@bank')->assertSee('Cash at our office')->assertSee('SUB-'.now()->year.'-00001')->assertSee('₹4,000.00');
        $page->assertDontSee('Pay online');   // no gateway keys set

        $receptionist = User::factory()->create(['organization_id' => $this->alpha->id])->assignRole('receptionist');
        $this->actingAs($receptionist)->get('/subscription')->assertForbidden();
    }

    public function test_a_read_only_clinic_can_still_open_the_subscription_page_to_pay(): void
    {
        $this->alpha->update(['paid_until' => today()->subDays(40)]);

        $this->actingAs($this->adminA)->get('/subscription')->assertOk()->assertSee('read-only');
        $this->post('/patients', ['name' => 'Blocked', 'gender' => 'male', 'phone' => '9811100001'])->assertSessionHas('error');
    }

    // ═══ paying online ═══

    private function razorpay(): void
    {
        config(['clinic.razorpay.key_id' => 'rzp_test_key', 'clinic.razorpay.key_secret' => 'topsecret', 'clinic.razorpay.webhook_secret' => 'hooksecret']);
    }

    private function fakeOrder(string $id = 'order_ABC123'): void
    {
        Http::fake(['api.razorpay.com/v1/orders' => Http::response(['id' => $id, 'amount' => 600000, 'currency' => 'INR'], 200)]);
    }

    private function startOnline(int $months = 3, string $orderId = 'order_ABC123')
    {
        $this->razorpay();
        $this->fakeOrder($orderId);

        return $this->actingAs($this->adminA)->postJson('/subscription/pay', ['months' => $months]);
    }

    private function signature(string $order, string $payment): string
    {
        return hash_hmac('sha256', "{$order}|{$payment}", 'topsecret');
    }

    public function test_online_buttons_appear_only_when_the_gateway_is_set_up(): void
    {
        $this->actingAs($this->adminA)->get('/subscription')->assertDontSee('Pay online');
        $this->razorpay();
        $this->get('/subscription')->assertSee('Pay online')->assertSee('3 months')->assertSee('₹6,000.00')->assertSee('checkout.razorpay.com');
    }

    public function test_starting_an_online_payment_creates_an_order_for_the_right_amount(): void
    {
        $this->startOnline(3)->assertOk()->assertJson(['key' => 'rzp_test_key', 'order_id' => 'order_ABC123', 'amount' => 600000]);

        $order = SubscriptionOrder::firstOrFail();
        $this->assertSame($this->alpha->id, $order->organization_id);
        $this->assertSame(3, $order->months);
        $this->assertSame('6000.00', $order->amount);
        $this->assertSame('created', $order->status);
        Http::assertSent(fn ($request) => $request['amount'] === 600000 && $request['currency'] === 'INR' && $request->hasHeader('Authorization'));
        $this->assertSame(0, OrganizationPayment::count());   // nothing is paid until Razorpay says so
    }

    public function test_starting_an_online_payment_is_checked(): void
    {
        $this->actingAs($this->adminA)->postJson('/subscription/pay', ['months' => 3])->assertStatus(422);       // not set up
        $this->razorpay();
        $this->actingAs($this->adminA)->postJson('/subscription/pay', ['months' => 5])->assertStatus(422);        // not a choice
        $this->alpha->update(['price_per_branch' => 0]);
        config(['clinic.price_per_branch' => 0]);
        $this->actingAs($this->adminA)->postJson('/subscription/pay', ['months' => 3])->assertStatus(422);        // no price yet
        $this->alpha->update(['price_per_branch' => 1000]);
        Http::fake(['api.razorpay.com/*' => Http::response(['error' => ['description' => 'Bad key']], 401)]);
        $this->actingAs($this->adminA)->postJson('/subscription/pay', ['months' => 3])->assertStatus(502);        // gateway refused
        $this->assertSame(0, SubscriptionOrder::count());
    }

    public function test_a_verified_online_payment_is_recorded_covers_the_clinic_and_is_invoiced_once(): void
    {
        $this->startOnline(3);
        $body = ['razorpay_order_id' => 'order_ABC123', 'razorpay_payment_id' => 'pay_XYZ789', 'razorpay_signature' => $this->signature('order_ABC123', 'pay_XYZ789')];

        $this->actingAs($this->adminA)->postJson('/subscription/verify', $body)->assertOk()->assertJsonPath('redirect', route('subscription.show'));
        $this->postJson('/subscription/verify', $body)->assertOk();   // the same report again changes nothing

        $payment = OrganizationPayment::firstOrFail();
        $this->assertSame(1, OrganizationPayment::count());
        $this->assertSame('online', $payment->mode);
        $this->assertSame('online', $payment->source);
        $this->assertSame('pay_XYZ789', $payment->gateway_payment_id);
        $this->assertSame('6000.00', $payment->amount);
        $this->assertSame(3, $payment->months);
        $this->assertNotNull($payment->invoice_number);
        $this->assertSame(today()->addMonthsNoOverflow(3)->toDateString(), $this->alpha->fresh()->paid_until->toDateString());
        $this->assertSame('paid', SubscriptionOrder::firstOrFail()->status);
        Mail::assertSent(SubscriptionPaymentReceived::class, 1);
    }

    public function test_a_forged_or_foreign_confirmation_is_refused(): void
    {
        $this->startOnline(1);

        $this->actingAs($this->adminA)->postJson('/subscription/verify', ['razorpay_order_id' => 'order_ABC123', 'razorpay_payment_id' => 'pay_FAKE', 'razorpay_signature' => 'forged'])->assertStatus(422);
        $this->assertSame(0, OrganizationPayment::count());

        // a genuine signature, but for another clinic's order
        $this->actingAs($this->adminB)->postJson('/subscription/verify', ['razorpay_order_id' => 'order_ABC123', 'razorpay_payment_id' => 'pay_1', 'razorpay_signature' => $this->signature('order_ABC123', 'pay_1')])->assertNotFound();
        $this->assertSame(0, OrganizationPayment::count());
        $this->assertNull($this->beta->fresh()->paid_until);
    }

    public function test_a_read_only_clinic_can_pay_online_and_is_restored(): void
    {
        $this->alpha->update(['paid_until' => today()->subDays(60)]);
        $this->startOnline(1)->assertOk();
        $this->postJson('/subscription/verify', ['razorpay_order_id' => 'order_ABC123', 'razorpay_payment_id' => 'pay_R1', 'razorpay_signature' => $this->signature('order_ABC123', 'pay_R1')])->assertOk();

        $this->assertSame('active', $this->alpha->fresh()->subscriptionState());
        $this->post('/patients', ['name' => 'Back', 'gender' => 'male', 'phone' => '9811100002'])->assertSessionHasNoErrors();
    }

    private function webhook(array $payload, ?string $signature = null)
    {
        $body = json_encode($payload);
        $signature ??= hash_hmac('sha256', $body, 'hooksecret');

        return $this->call('POST', '/webhooks/razorpay', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_RAZORPAY_SIGNATURE' => $signature], $body);
    }

    private function captured(string $order = 'order_ABC123', string $payment = 'pay_HOOK1', int $amount = 200000, string $currency = 'INR'): array
    {
        return ['event' => 'payment.captured', 'payload' => ['payment' => ['entity' => ['id' => $payment, 'order_id' => $order, 'status' => 'captured', 'amount' => $amount, 'currency' => $currency]]]];
    }

    public function test_the_webhook_records_a_payment_even_if_the_browser_was_closed(): void
    {
        $this->startOnline(1);

        $this->webhook($this->captured())->assertOk();
        $this->webhook($this->captured())->assertOk();   // Razorpay retries: still once

        $this->assertSame(1, OrganizationPayment::count());
        $this->assertSame('pay_HOOK1', OrganizationPayment::first()->gateway_payment_id);
        $this->assertSame('paid', SubscriptionOrder::first()->status);
        $this->assertSame(today()->addMonthNoOverflow()->toDateString(), $this->alpha->fresh()->paid_until->toDateString());
    }

    public function test_the_webhook_does_not_mark_an_order_paid_when_amount_or_currency_differ(): void
    {
        $this->startOnline(1);
        $expected = to_paise(SubscriptionOrder::first()->amount);

        foreach ([$this->captured('order_ABC123', 'pay_LOW', 100, 'INR'), $this->captured('order_ABC123', 'pay_USD', $expected, 'USD')] as $payload) {
            $this->webhook($payload)->assertOk();   // 200 so Razorpay does not retry forever
        }
        $noAmount = $this->captured();
        unset($noAmount['payload']['payment']['entity']['amount']);
        $this->webhook($noAmount)->assertOk();

        $this->assertSame(0, OrganizationPayment::count());
        $this->assertSame('created', SubscriptionOrder::first()->status);

        $this->webhook($this->captured('order_ABC123', 'pay_OK', $expected))->assertOk();
        $this->assertSame(1, OrganizationPayment::count());
        $this->assertSame('paid', SubscriptionOrder::first()->status);
    }

    public function test_the_webhook_ignores_forgeries_other_events_and_unknown_orders(): void
    {
        $this->startOnline(1);

        $this->webhook($this->captured(), 'not-the-signature')->assertStatus(400);
        $this->call('POST', '/webhooks/razorpay', [], [], [], ['CONTENT_TYPE' => 'application/json'], json_encode($this->captured()))->assertStatus(400);   // no signature at all
        $this->webhook(['event' => 'payment.failed', 'payload' => ['payment' => ['entity' => ['id' => 'pay_X', 'order_id' => 'order_ABC123']]]])->assertOk();
        $this->webhook($this->captured('order_UNKNOWN', 'pay_Y'))->assertOk();

        $this->assertSame(0, OrganizationPayment::count());
        $this->assertSame('created', SubscriptionOrder::first()->status);
    }

    public function test_the_webhook_is_closed_when_no_secret_is_configured(): void
    {
        config(['clinic.razorpay.webhook_secret' => null]);
        $this->call('POST', '/webhooks/razorpay', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_RAZORPAY_SIGNATURE' => hash_hmac('sha256', '{}', '')], '{}')->assertStatus(400);
    }

    // ═══ signing in as a clinic, to help ═══

    public function test_the_owner_can_work_inside_a_clinic_and_it_is_recorded_everywhere(): void
    {
        $this->actingAs($this->owner)->post("/platform/organizations/{$this->alpha->id}/impersonate")->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($this->adminA);
        $this->get('/dashboard')->assertOk()->assertSee('Support mode')->assertSee('Return to the platform');
        $this->assertNull($this->adminA->fresh()->last_login_at);                                                     // helping is not the clinic signing in
        $this->assertDatabaseHas('platform_activity', ['event' => 'impersonation_started', 'organization_id' => $this->alpha->id, 'user_id' => $this->owner->id]);

        // what is done is marked in the clinic's own audit trail as support
        $this->post('/patients', ['name' => 'Helped Patient', 'gender' => 'male', 'phone' => '9811100003'])->assertSessionHasNoErrors();   // the work itself goes through as usual

        $this->post('/impersonation/stop')->assertRedirect(route('platform.organizations.index'));
        $this->assertAuthenticatedAs($this->owner);
        $this->assertDatabaseHas('platform_activity', ['event' => 'impersonation_ended', 'organization_id' => $this->alpha->id]);
        $this->get('/dashboard')->assertRedirect(route('platform.organizations.index'));
    }

    public function test_support_sign_in_and_return_both_start_a_fresh_session(): void
    {
        $this->actingAs($this->owner)->withSession(['x' => 1]);
        $before = session()->getId();
        $this->post("/platform/organizations/{$this->alpha->id}/impersonate")->assertRedirect(route('dashboard'));
        $afterStart = session()->getId();
        $this->assertNotSame($before, $afterStart);
        $this->assertAuthenticatedAs($this->adminA);

        $this->post('/impersonation/stop')->assertRedirect(route('platform.organizations.index'));
        $this->assertNotSame($afterStart, session()->getId());
        $this->assertAuthenticatedAs($this->owner);
    }

    public function test_a_clinic_admin_is_refused_every_platform_action(): void
    {
        $this->actingAs($this->adminA);
        $this->post('/platform/organizations', ['clinic_name' => 'X'])->assertForbidden();
        $this->put("/platform/organizations/{$this->alpha->id}", ['name' => 'Hacked'])->assertForbidden();
        $this->post("/platform/organizations/{$this->alpha->id}/payments", ['amount' => 100])->assertForbidden();
        $this->post("/platform/organizations/{$this->beta->id}/impersonate")->assertForbidden();
    }

    public function test_audited_changes_made_in_support_mode_say_so(): void
    {
        $this->actingAs($this->owner)->post("/platform/organizations/{$this->alpha->id}/impersonate");
        $employee = Employee::factory()->create();
        Attendance::create(['employee_id' => $employee->id, 'attendance_date' => today(), 'status' => 'present']);

        $log = ActivityLog::withoutGlobalScopes()->where('subject_type', 'attendance')->latest('id')->firstOrFail();
        $this->assertSame($this->owner->id, $log->impersonated_by);

        $this->post('/impersonation/stop');
        Attendance::create(['employee_id' => $employee->id, 'attendance_date' => today()->subDay(), 'status' => 'present']);
        $this->assertNull(ActivityLog::withoutGlobalScopes()->where('subject_type', 'attendance')->latest('id')->first()->impersonated_by);
    }

    public function test_only_the_owner_can_do_it_and_only_into_an_active_clinic(): void
    {
        $this->actingAs($this->adminA)->post("/platform/organizations/{$this->beta->id}/impersonate")->assertForbidden();
        $this->post('/impersonation/stop')->assertForbidden();                                                         // not impersonating

        $this->beta->update(['is_active' => false]);
        $this->actingAs($this->owner)->post("/platform/organizations/{$this->beta->id}/impersonate")->assertForbidden();
        $this->assertAuthenticatedAs($this->owner);

        $this->beta->update(['is_active' => true]);
        $this->post("/platform/organizations/{$this->alpha->id}/impersonate");
        $this->post("/platform/organizations/{$this->beta->id}/impersonate")->assertForbidden();                       // no stacking
        $this->assertAuthenticatedAs($this->adminA);
    }

    public function test_the_customer_page_offers_it_only_where_it_can_work(): void
    {
        $this->actingAs($this->owner)->get("/platform/organizations/{$this->alpha->id}/edit")->assertSee('Sign in as this clinic');
        $this->beta->update(['is_active' => false]);
        $this->get("/platform/organizations/{$this->beta->id}/edit")->assertDontSee('Sign in as this clinic');
    }

    // ═══ a web address for each clinic ═══

    /** A page on a clinic's own address, e.g. $this->at('alpha.example.test', '/login'). */
    private function at(string $host, string $path): string
    {
        config(['clinic.base_domain' => 'example.test']);

        return "http://{$host}{$path}";
    }

    public function test_each_clinics_address_shows_its_own_login_page(): void
    {
        $this->get($this->at('alpha.example.test', '/login'))->assertOk()->assertSee('Alpha Clinic')->assertDontSee('Beta Clinic');
        $this->get($this->at('beta.example.test', '/login'))->assertOk()->assertSee('Beta Clinic')->assertDontSee('Alpha Clinic');
        $this->get($this->at('example.test', '/login'))->assertOk()->assertDontSee('Alpha Clinic')->assertDontSee('Beta Clinic');
        $this->get($this->at('www.example.test', '/login'))->assertOk();
        $this->get($this->at('nobody.example.test', '/login'))->assertNotFound();
        $this->get($this->at('other.domain.test', '/login'))->assertOk();   // not ours: treated as the main address
    }

    public function test_only_a_clinics_own_people_can_sign_in_on_its_address(): void
    {
        $this->post($this->at('alpha.example.test', '/login'), ['email' => $this->adminB->email, 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->post($this->at('alpha.example.test', '/login'), ['email' => $this->owner->email, 'password' => 'secret123'])->assertSessionHasErrors('email');   // the owner uses the main address
        $this->assertGuest();

        $this->post($this->at('alpha.example.test', '/login'), ['email' => $this->adminA->email, 'password' => 'password'])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($this->adminA);
    }

    public function test_someone_already_signed_in_cannot_use_another_clinics_address(): void
    {
        $this->actingAs($this->adminB)->get($this->at('alpha.example.test', '/dashboard'))->assertForbidden();
        $this->actingAs($this->adminB)->get($this->at('beta.example.test', '/dashboard'))->assertOk();
        $this->actingAs($this->adminB)->get($this->at('example.test', '/dashboard'))->assertOk();   // the main address works for everyone
    }

    public function test_addresses_are_unique_clean_and_not_reserved(): void
    {
        $this->actingAs($this->owner);
        $page = fn (string $sub) => $this->put("/platform/organizations/{$this->beta->id}", ['name' => 'Beta Clinic', 'max_branches' => 2, 'is_active' => 1, 'grace_days' => 7, 'subdomain' => $sub]);

        $page('alpha')->assertSessionHasErrors('subdomain');          // taken
        $page('Has Spaces')->assertSessionHasErrors('subdomain');
        $page('UPPER')->assertSessionHasErrors('subdomain');
        $page('www')->assertSessionHasErrors('subdomain');            // reserved
        $page('platform')->assertSessionHasErrors('subdomain');
        $page('-bad')->assertSessionHasErrors('subdomain');
        $page('beta-two')->assertSessionHasNoErrors();
        $this->assertSame('beta-two', $this->beta->fresh()->subdomain);
        $page('')->assertSessionHasNoErrors();
        $this->assertNull($this->beta->fresh()->subdomain);
    }

    public function test_a_new_clinic_gets_an_address_made_from_its_name_when_a_domain_is_set(): void
    {
        config(['clinic.base_domain' => 'example.test', 'app.url' => 'https://app.example.test']);
        $this->actingAs($this->owner)->post('/platform/organizations', ['clinic_name' => 'Smile Dental Care', 'admin_name' => 'Dr S', 'email' => 's@example.test', 'max_branches' => 1])->assertSessionHasNoErrors();
        $this->post('/platform/organizations', ['clinic_name' => 'Smile Dental Care', 'admin_name' => 'Dr T', 'email' => 't@example.test', 'max_branches' => 1]);
        $this->post('/platform/organizations', ['clinic_name' => 'Chosen', 'admin_name' => 'Dr C', 'email' => 'c@example.test', 'max_branches' => 1, 'subdomain' => 'my-own']);

        $this->assertSame(['smile-dental-care', 'smile-dental-care-2', 'my-own'], Organization::whereIn('name', ['Smile Dental Care', 'Chosen'])->orderBy('id')->pluck('subdomain')->all());
        $this->assertSame('https://my-own.example.test', Organization::where('subdomain', 'my-own')->first()->url());
        $this->get('/platform/organizations/'.Organization::where('subdomain', 'my-own')->value('id').'/edit')->assertSee('https://my-own.example.test');
    }

    public function test_without_a_domain_nothing_changes(): void
    {
        config(['clinic.path_sites' => false]);   // with neither a base domain nor clinic names in the path, a new clinic gets no address (the default now gives one: see ClinicPathSitesTest)
        $this->assertNull($this->alpha->url());
        $this->get('http://alpha.example.test/login')->assertOk()->assertDontSee('Alpha Clinic');
        $this->actingAs($this->owner)->post('/platform/organizations', ['clinic_name' => 'Plain', 'admin_name' => 'P', 'email' => 'p@example.test', 'max_branches' => 1])->assertSessionHasNoErrors();
        $this->assertNull(Organization::where('name', 'Plain')->value('subdomain'));
    }

    // ═══ confirming an e-mail address ═══

    private function signUp(array $over = [])
    {
        config(['clinic.allow_signup' => true]);

        return $this->post('/start', array_merge(['clinic_name' => 'Gamma', 'name' => 'Dr G', 'email' => 'gamma@example.test', 'phone' => '9811122200', 'password' => 'secret123', 'password_confirmation' => 'secret123'], $over));
    }

    public function test_a_new_clinic_must_confirm_its_e_mail_when_that_is_required(): void
    {
        Notification::fake();
        config(['clinic.require_email_verification' => true]);

        $this->signUp()->assertRedirect(route('verification.notice'));
        $admin = User::where('email', 'gamma@example.test')->firstOrFail();
        $this->assertNull($admin->email_verified_at);
        Notification::assertSentTo($admin, VerifyEmail::class);

        $this->get('/dashboard')->assertRedirect(route('verification.notice'));
        $this->get('/patients')->assertRedirect(route('verification.notice'));
        $this->get(route('verification.notice'))->assertOk()->assertSee('Confirm your e-mail')->assertSee('gamma@example.test');

        $link = URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $admin->id, 'hash' => sha1($admin->getEmailForVerification())]);
        $this->get($link)->assertRedirect(route('dashboard'));
        $this->assertNotNull($admin->fresh()->email_verified_at);
        $this->get('/dashboard')->assertOk();
        $this->get(route('verification.notice'))->assertRedirect(route('dashboard'));
    }

    public function test_the_confirmation_link_cannot_be_forged_or_used_by_someone_else(): void
    {
        Notification::fake();
        config(['clinic.require_email_verification' => true]);
        $this->signUp();
        $admin = User::where('email', 'gamma@example.test')->firstOrFail();

        $this->get("/email/verify/{$admin->id}/".sha1($admin->email))->assertForbidden();                                   // not signed
        $wrong = URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $admin->id, 'hash' => 'wronghash']);
        $this->get($wrong)->assertForbidden();
        $this->assertNull($admin->fresh()->email_verified_at);

        $link = URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $admin->id, 'hash' => sha1($admin->email)]);
        $this->actingAs($this->adminA)->get($link)->assertForbidden();                                                      // someone else's link
        $this->assertNull($admin->fresh()->email_verified_at);
    }

    public function test_the_link_can_be_sent_again(): void
    {
        Notification::fake();
        config(['clinic.require_email_verification' => true]);
        $this->signUp();
        $admin = User::where('email', 'gamma@example.test')->firstOrFail();

        $this->post('/email/verification-notification')->assertSessionHas('success');
        Notification::assertSentToTimes($admin, VerifyEmail::class, 2);
    }

    public function test_e_mail_confirmation_is_off_by_default_and_does_not_touch_existing_people(): void
    {
        $this->signUp()->assertRedirect(route('dashboard'));
        $this->assertNotNull(User::where('email', 'gamma@example.test')->value('email_verified_at'));   // verified straight away when not required

        config(['clinic.require_email_verification' => true]);
        $unverified = User::factory()->unverified()->create(['organization_id' => $this->alpha->id])->assignRole('admin');
        $unverified->branches()->attach(Branch::withoutGlobalScopes()->where('organization_id', $this->alpha->id)->value('id'));
        $this->actingAs($this->adminA)->get('/dashboard')->assertOk();                                      // existing, verified
        $this->actingAs($unverified)->get('/dashboard')->assertRedirect(route('verification.notice'));
        $this->actingAs($this->owner)->get('/platform/organizations')->assertOk();                          // the platform owner is exempt
    }

    public function test_people_added_by_an_admin_or_the_owner_are_already_verified(): void
    {
        $this->actingAs($this->adminA)->post('/users', [
            'name' => 'Staff', 'email' => 'staff@alpha.test', 'role' => 'receptionist', 'password' => 'secret123', 'password_confirmation' => 'secret123',
            'is_active' => 1, 'branches' => [Branch::withoutGlobalScopes()->where('organization_id', $this->alpha->id)->value('id')],
        ])->assertSessionHasNoErrors();
        $this->assertNotNull(User::where('email', 'staff@alpha.test')->value('email_verified_at'));

        $this->actingAs($this->owner)->post('/platform/organizations', ['clinic_name' => 'Made By Owner', 'admin_name' => 'O', 'email' => 'o@example.test', 'max_branches' => 1]);
        $this->assertNotNull(User::where('email', 'o@example.test')->value('email_verified_at'));
    }
}
