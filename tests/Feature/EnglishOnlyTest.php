<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\UsesClinicAddress;
use Tests\TestCase;

/**
 * Transformation A-1: the product is English only. No locale machinery, no language controls, no window.t()/I18N left in
 * first-party scripts or views, and every browser-script message that used to go through window.t() is still present as
 * a plain English literal (the manifest below was captured from the code before the helper was removed).
 */
class EnglishOnlyTest extends TestCase
{
    use UsesClinicAddress;
    use RefreshDatabase;

    /**
     * The 62 distinct strings that went through window.t(). Fragment entries (the ones the plan reviewed by hand) are
     * checked as substrings, because they are now part of one complete sentence template.
     */
    private static function manifestStrings(): array
    {
        $strings = [
            'Are you sure?', 'Yes', 'Yes, continue', 'No patient found', 'No patient found for', 'Register', 'as a new patient',
            'Click to see patients, or type a name, phone or ID…', 'Looking…', 'Loading more patients…', 'No patients yet.',
            'Could not search. Please try again.', 'Free times for this doctor', 'min',
            'The doctor has no free time on this day. Pick another day.', 'Something went wrong. Please try again.',
            'Could not reach the server. Please try again.', 'Unpin menu', 'Pin menu open', 'Let the menu hide again',
            'Keep the menu open', 'From date', 'To date', 'Select date', 'Select time', 'Enter the total amount first.',
            'Fill in the instalment details to see the schedule.', 'Could not calculate the schedule.', 'No service found',
            'Select service…', 'Item discount cannot exceed the item amount.', 'Discount cannot exceed the subtotal.',
            'Payment cannot exceed the grand total.', 'Save the bill and record the payment?', 'Yes, save',
            'Could not add the service. Please try again.', 'Consultation', 'Nothing recorded',
            'No treatment planned or done on this tooth.', 'No findings recorded yet.', 'Void this entry', 'Procedure',
            'Usual cost', 'Reverse payroll', 'Medicine', 'Dose', 'Frequency', 'Duration', 'Today', 'Month', 'Week', 'Day',
            'Agenda', 'No appointments in this period.', 'Could not load appointments.',
            'Shaded times are outside this doctor’s working hours, in a break or on leave; they cannot be booked.',
            'This doctor has no working hours set up yet, so any time can be booked.', 'Could not move the appointment.',
            'The doctor is busy then', 'Move it anyway?', 'Yes, move it', 'Could not reach the server. Nothing was changed.',
        ];

        return $strings;
    }

    private static function scriptFiles(): array
    {
        $js = array_merge(glob(base_path('public/js/*.js')), glob(base_path('public/js/modules/*.js')));
        $views = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(resource_path('views')));
        foreach ($it as $f) {
            if ($f->isFile() && str_ends_with($f->getFilename(), '.php')) {
                $views[] = $f->getPathname();
            }
        }

        return [$js, $views];
    }

    /** Script text that carried window.t() calls: the shared JS plus the calendar view. */
    private function scriptCorpus(): string
    {
        [$js] = self::scriptFiles();
        $text = '';
        foreach (array_merge($js, [resource_path('views/appointments/calendar.blade.php')]) as $f) {
            $text .= file_get_contents($f)."\n";
        }

        return $text;
    }

    public function test_manifest_has_62_distinct_strings(): void
    {
        $this->assertCount(62, array_unique(self::manifestStrings()));
    }

    #[DataProvider('manifestProvider')]
    public function test_every_script_string_is_still_an_english_literal(string $s): void
    {
        $this->assertStringContainsString($s, $this->scriptCorpus(), "Missing English script string: {$s}");
    }

    public static function manifestProvider(): array
    {
        return array_map(fn ($s) => [$s], self::manifestStrings());
    }

    public function test_no_window_t_or_i18n_left_in_first_party_scripts_and_views(): void
    {
        [$js, $views] = self::scriptFiles();
        foreach (array_merge($js, $views) as $file) {
            $text = file_get_contents($file);
            $this->assertStringNotContainsString('window.t(', $text, $file);
            $this->assertStringNotContainsString('I18N', $text, $file);
            $this->assertStringNotContainsString('i18n-', $text, $file);
            $this->assertStringNotContainsString('locale-switcher', $text, $file);
        }
    }

    public function test_no_language_routes_exist(): void
    {
        foreach (Route::getRoutes() as $route) {
            $this->assertNotSame('locale.switch', $route->getName());
            $this->assertNotSame('locale', trim($route->uri(), '/'));
        }
        $this->post('/locale', ['locale' => 'ta'])->assertStatus(404);
    }

    public function test_locale_machinery_files_and_columns_are_gone(): void
    {
        foreach (['app/Support/Locales.php', 'app/Support/TranslationScanner.php', 'app/Http/Middleware/SetLocale.php',
            'app/Http/Controllers/LocaleController.php', 'app/Console/Commands/I18nCoverage.php', 'config/i18n.php',
            'routes/modules/i18n.php', 'lang/ta', 'lang/hi', 'lang/ta.json', 'lang/hi.json', 'public/js/i18n.js'] as $path) {
            $this->assertFileDoesNotExist(base_path($path));
        }
        $this->assertDirectoryExists(base_path('lang/en'));
        $this->assertFalse(Schema::hasColumn('users', 'locale'));
        $this->assertFalse(Schema::hasColumn('patient_accounts', 'locale'));
    }

    public function test_no_language_controls_are_rendered(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $admin = User::factory()->create()->assignRole('admin');

        $pages = [
            'login' => $this->get('/login'),
            'portal login' => $this->get('/patient/login'),
            'coming soon' => $this->get('/'),
            'dashboard' => $this->actingAs($admin)->get('/dashboard'),
        ];
        foreach ($pages as $name => $res) {
            $res->assertOk();
            $html = $res->getContent();
            $this->assertStringNotContainsString('name="locale"', $html, $name);
            $this->assertStringNotContainsString('i18n-switcher', $html, $name);
            $this->assertStringNotContainsString('bi-translate', $html, $name);
            $this->assertStringNotContainsString('தமிழ்', $html, $name);
            $this->assertStringNotContainsString('हिन्दी', $html, $name);
            $this->assertStringContainsString('lang="en"', $html, $name);
        }
    }
}
