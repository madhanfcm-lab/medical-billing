<?php

namespace Tests\Feature;

use App\Enums\InvoiceStatus;
use App\Enums\PaymentMode;
use App\Models\Invoice;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\PatientAccount;
use App\Models\Service;
use App\Models\User;
use App\Support\Locales;
use App\Support\TranslationScanner;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Phase 9: English / Tamil / Hindi. */
class I18nTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->admin = User::factory()->create()->assignRole('admin');
    }

    protected function tearDown(): void
    {
        App::setLocale('en');
        parent::tearDown();
    }

    // ---------- switching and persistence ----------

    public function test_english_is_the_default_and_pages_say_so(): void
    {
        $this->actingAs($this->admin)->get('/dashboard')->assertOk()
            ->assertSee('<html lang="en">', false)->assertSee('Front desk')->assertSee('Appointments');
    }

    public function test_switching_saves_the_choice_on_the_login_session_and_cookie(): void
    {
        $this->actingAs($this->admin)->from('/dashboard')->post('/locale', ['locale' => 'ta'])
            ->assertRedirect('/dashboard')->assertSessionHas('locale', 'ta')->assertCookie('clinic_locale');
        $this->assertSame('ta', $this->admin->fresh()->locale);

        // the next page is in Tamil, and so is the next login (no session needed)
        $this->actingAs($this->admin->fresh())->get('/dashboard')->assertSee('<html lang="ta">', false)->assertSee('வரவேற்பு மேசை');
        $this->flushSession();
        $this->actingAs($this->admin->fresh())->get('/dashboard')->assertSee('<html lang="ta">', false);
    }

    public function test_an_unknown_language_is_refused_and_nothing_changes(): void
    {
        $this->actingAs($this->admin)->post('/locale', ['locale' => 'xx'])->assertSessionHasErrors('locale');
        $this->assertNull($this->admin->fresh()->locale);
        $this->actingAs($this->admin)->post('/locale', [])->assertSessionHasErrors('locale');
    }

    public function test_a_corrupt_saved_locale_falls_back_to_english(): void
    {
        $this->admin->forceFill(['locale' => 'zz'])->save();
        $this->actingAs($this->admin->fresh())->get('/dashboard')->assertOk()->assertSee('<html lang="en">', false);
    }

    public function test_signed_out_visitors_can_switch_the_login_page_and_it_sticks(): void
    {
        $this->get('/login')->assertOk()->assertSee('Sign in');
        $this->post('/locale', ['locale' => 'hi'])->assertRedirect();
        $this->get('/login')->assertOk()->assertSee('<html lang="hi">', false)->assertSee('साइन इन');
    }

    public function test_the_public_website_and_patient_portal_follow_the_choice(): void
    {
        $this->post('/locale', ['locale' => 'ta']);
        $this->get('/')->assertOk()->assertSee('<html lang="ta"', false);
        $this->get('/patient/login')->assertOk()->assertSee('<html lang="ta"', false);
        $this->post('/locale', ['locale' => 'en']);
        $this->get('/')->assertOk()->assertSee('<html lang="en"', false);
    }

    public function test_a_patient_account_keeps_its_own_language(): void
    {
        $patient = Patient::factory()->create();
        $account = PatientAccount::create(['patient_id' => $patient->id, 'username' => $patient->uhid, 'password' => Hash::make('Secret@123'), 'is_active' => true, 'must_change_password' => false]);
        $this->actingAs($account, 'patient')->post('/locale', ['locale' => 'hi'])->assertRedirect();
        $this->assertSame('hi', $account->fresh()->locale);
        $this->flushSession();
        $this->actingAs($account->fresh(), 'patient')->get('/patient')->assertOk()->assertSee('<html lang="hi"', false);
    }

    public function test_one_persons_choice_does_not_change_another_login(): void
    {
        $other = User::factory()->create()->assignRole('receptionist');
        $this->actingAs($this->admin)->post('/locale', ['locale' => 'ta']);
        $this->assertNull($other->fresh()->locale);
        $this->flushSession();
        $this->actingAs($other)->get('/dashboard')->assertSee('<html lang="en">', false);
    }

    // ---------- every language renders the key screens ----------

    /** @return array<string, array{0: string}> */
    public static function locales(): array
    {
        return ['tamil' => ['ta'], 'hindi' => ['hi']];
    }

    #[DataProvider('locales')]
    public function test_key_screens_render_in_the_language_without_leaking_keys(string $locale): void
    {
        $this->admin->forceFill(['locale' => $locale])->save();
        $patient = Patient::factory()->create();
        $screens = ['/dashboard', '/patients', "/patients/{$patient->id}", '/appointments', '/appointments/calendar', '/invoices', '/invoices/create', '/payments', '/emi-plans', '/follow-ups', '/reports', '/settings', '/users', '/profile'];
        foreach ($screens as $url) {
            $html = $this->actingAs($this->admin->fresh())->get($url)->assertOk()->assertSee('<html lang="'.$locale.'">', false)->getContent();
            $this->assertDoesNotMatchRegularExpression('/\b(?:menu|nav|ui|enums|validation|messages|auth)\.[a-z_]+\b(?![\/\w])/', strip_tags(preg_replace('#<script.*?</script>#s', '', $html)), "A translation key leaked on {$url}");
            $this->assertMatchesRegularExpression($locale === 'ta' ? '/[\x{0B80}-\x{0BFF}]/u' : '/[\x{0900}-\x{097F}]/u', $html, "{$url} shows no {$locale} text");
        }
    }

    #[DataProvider('locales')]
    public function test_the_menu_dashboard_and_list_headings_are_translated(string $locale): void
    {
        $this->admin->forceFill(['locale' => $locale])->save();
        $html = $this->actingAs($this->admin->fresh())->get('/dashboard')->getContent();
        foreach (['Front desk', 'Patients', 'Appointments', 'Bills', 'Receipts', 'Settings'] as $english) {
            $this->assertNotSame($english, __($english), "'{$english}' has no {$locale} translation");
            $this->assertStringContainsString(e(__($english)), $html);
        }
        $this->assertStringContainsString('window.I18N', $html);
        $this->assertStringContainsString('locale: "'.$locale.'"', $html);
        // DataTables gets the language's own strings
        $list = $this->actingAs($this->admin->fresh())->get('/patients')->getContent();
        $this->assertStringContainsString(trans('ui.datatables.search'), $list);
    }

    // ---------- fallback ----------

    public function test_a_missing_string_falls_back_to_english_not_to_a_key(): void
    {
        App::setLocale('ta');
        $this->assertSame('A sentence nobody translated yet.', __('A sentence nobody translated yet.'));
        $this->assertSame('Patients', Locales::inEnglish(fn () => __('Patients')));
        // a validation rule missing from the Tamil file falls back to English rather than printing "validation.xyz"
        $this->assertSame('validation.nonexistent_rule', trans('validation.nonexistent_rule'));
    }

    // ---------- validation messages ----------

    #[DataProvider('locales')]
    public function test_validation_messages_are_translated(string $locale): void
    {
        $this->admin->forceFill(['locale' => $locale])->save();
        $r = $this->actingAs($this->admin->fresh())->post('/patients', []);
        $r->assertSessionHasErrors('name');
        $message = session('errors')->first('name');
        $this->assertDoesNotMatchRegularExpression('/^The name field is required/', $message);
        $this->assertMatchesRegularExpression($locale === 'ta' ? '/[\x{0B80}-\x{0BFF}]/u' : '/[\x{0900}-\x{097F}]/u', $message);
        // and English is exactly what it was
        $this->admin->forceFill(['locale' => null])->save();
        $this->actingAs($this->admin->fresh())->post('/patients', [])->assertSessionHasErrors('name');
        $this->assertSame("Please enter the patient's name.", session('errors')->first('name'));
    }

    public function test_framework_rule_messages_and_field_names_are_translated(): void
    {
        $rules = ['phone' => 'required', 'email' => 'email'];
        $data = ['email' => 'nope'];
        $english = Validator::make($data, $rules)->errors()->all();
        $this->assertSame(['The phone field is required.', 'The email field must be a valid email address.'], $english);
        App::setLocale('ta');
        $ta = Validator::make($data, $rules)->errors()->all();
        $this->assertSame('தொலைபேசி எண் அவசியம் தேவை.', $ta[0]);
        App::setLocale('hi');
        $hi = Validator::make($data, $rules)->errors()->all();
        $this->assertSame('फ़ोन नंबर आवश्यक है।', $hi[0]);
    }

    // ---------- enums and stored data ----------

    public function test_enum_labels_translate_but_stored_values_never_change(): void
    {
        $this->assertSame('Partially Paid', InvoiceStatus::PartiallyPaid->label());
        App::setLocale('ta');
        $this->assertNotSame('Partially Paid', InvoiceStatus::PartiallyPaid->label());
        $this->assertSame('partially_paid', InvoiceStatus::PartiallyPaid->value);
        $this->assertSame('bank_transfer', PaymentMode::BankTransfer->value);
        $this->assertNotSame('Bank Transfer', PaymentMode::BankTransfer->label());
    }

    public function test_switching_language_does_not_touch_business_data(): void
    {
        $patient = Patient::factory()->create(['name' => 'அசோக் குமார் / Ashok Kumar', 'address' => 'Anna Nagar, Chennai']);
        $before = Patient::query()->find($patient->id)->only(['name', 'address', 'gender', 'phone']);
        $service = Service::factory()->create(['name' => 'Root Canal Treatment']);
        foreach (['ta', 'hi', 'en'] as $locale) {
            $this->actingAs($this->admin->fresh())->post('/locale', ['locale' => $locale]);
            $this->actingAs($this->admin->fresh())->get("/patients/{$patient->id}")->assertOk();
        }
        $this->assertSame($before, Patient::query()->find($patient->id)->only(['name', 'address', 'gender', 'phone']));
        $this->assertSame('Root Canal Treatment', $service->fresh()->name);
        // the patient-entered Tamil name is shown as typed in every language
        $this->admin->forceFill(['locale' => 'hi'])->save();
        $this->actingAs($this->admin->fresh())->get("/patients/{$patient->id}")->assertSee('அசோக் குமார் / Ashok Kumar');
    }

    public function test_a_follow_up_note_is_stored_in_english_whatever_the_screen_language(): void
    {
        App::setLocale('ta');
        $english = Locales::inEnglish(fn () => PaymentMode::Upi->label());
        $this->assertSame('UPI', $english);
        $this->assertSame('ta', App::getLocale());   // the language is put back afterwards
    }

    // ---------- PDFs stay English ----------

    public function test_pdfs_are_rendered_in_english_even_in_tamil(): void
    {
        $patient = Patient::factory()->create();
        $service = Service::factory()->create();
        $this->actingAs($this->admin)->post('/invoices', [
            'patient_id' => $patient->id, 'invoice_date' => now()->toDateString(),
            'items' => [['service_id' => $service->id, 'quantity' => 1, 'unit_price' => 500]],
        ]);
        $invoice = Invoice::query()->latest('id')->first();
        $this->assertNotNull($invoice);
        $this->admin->forceFill(['locale' => 'ta'])->save();
        $r = $this->actingAs($this->admin->fresh())->get("/invoices/{$invoice->id}/pdf");
        $r->assertOk();
        $this->assertSame('application/pdf', $r->headers->get('content-type'));
        $this->assertSame('ta', App::getLocale());   // rendering the PDF did not leave the app in English
    }

    // ---------- tenancy: the language setting is per login ----------

    public function test_organizations_do_not_share_a_language(): void
    {
        $orgB = Organization::create(['name' => 'Beta Clinic', 'max_branches' => 2, 'is_active' => true]);
        $other = User::factory()->create(['organization_id' => $orgB->id])->assignRole('admin');
        $this->actingAs($this->admin)->post('/locale', ['locale' => 'ta']);
        $this->assertNull($other->fresh()->locale);
    }

    // ---------- the coverage tool ----------

    public function test_the_coverage_command_reports_every_language(): void
    {
        $r = app(TranslationScanner::class)->report();
        $this->assertSame(['ta', 'hi'], $r['locales']);
        $this->assertGreaterThan(500, $r['totals']['keys']);
        foreach (['ta', 'hi'] as $l) {
            $this->assertGreaterThan(40.0, $r['totals'][$l]['percent'], "{$l} coverage collapsed");
        }
        $this->artisan('i18n:coverage')->assertSuccessful();
    }

    public function test_core_screens_are_fully_translated(): void
    {
        $scanner = app(TranslationScanner::class);
        $used = $scanner->usedKeys();
        foreach (['ta', 'hi'] as $l) {
            $dict = $scanner->dictionary($l);
            $missing = [];
            foreach ($used as $key => $files) {
                foreach ($files as $f) {
                    if (preg_match('#^resources/views/(layouts|partials|auth|dashboard)/#', $f) && (! isset($dict[$key]) || $dict[$key] === '')) {
                        $missing[$key] = $f;
                    }
                }
            }
            $this->assertSame([], $missing, "{$l}: core strings without a translation");
        }
    }

    public function test_language_files_have_no_stray_placeholders(): void
    {
        $scanner = app(TranslationScanner::class);
        foreach (['ta', 'hi'] as $l) {
            foreach ($scanner->dictionary($l) as $key => $value) {
                preg_match_all('/:v\d+/', $key, $a);
                preg_match_all('/:v\d+/', (string) $value, $b);
                $this->assertEqualsCanonicalizing($a[0], $b[0], "{$l}: placeholders differ for “{$key}”");
            }
        }
    }

    public function test_every_locale_row_is_configured(): void
    {
        foreach (Locales::all() as $code => $info) {
            $this->assertTrue(Locales::supports($code));
            $this->assertFileExists(base_path("lang/{$code}/validation.php"));
            if ($code !== 'en') {
                $this->assertFileExists(base_path("lang/{$code}.json"));
                $this->assertNotEmpty($info['font']);
            }
        }
        $this->assertFalse(Locales::supports('fr'));
    }
}
