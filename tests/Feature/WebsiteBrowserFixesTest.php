<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\UsesClinicAddress;
use Tests\TestCase;

/** Defects found by the browser pass: an "&" in the clinic name was escaped twice in the page title, and the name wordmark could push the menu off a phone. */
class WebsiteBrowserFixesTest extends TestCase
{
    use UsesClinicAddress;
    use RefreshDatabase;

    public function test_an_ampersand_in_the_clinic_name_is_escaped_once_in_the_page_title(): void
    {
        $org = Organization::query()->firstOrFail();
        Setting::setMany(['hospital_name' => 'Smile Dental & Family Clinic'], $org->id);

        $html = $this->get('/')->assertOk()->getContent();

        $this->assertStringContainsString('Smile Dental &amp; Family Clinic</title>', $html);
        $this->assertStringNotContainsString('&amp;amp;', $html);
    }

    public function test_the_text_wordmark_is_one_line_and_cut_with_an_ellipsis(): void
    {
        $css = file_get_contents(public_path('css/site.css'));

        $this->assertMatchesRegularExpression('/\.logo-wordmark\s*\{[^}]*white-space:\s*nowrap[^}]*text-overflow:\s*ellipsis/', $css);
    }

    public function test_the_invoice_and_search_scripts_write_their_messages_into_the_page(): void
    {
        $invoice = file_get_contents(public_path('js/invoice-form.js'));
        $app = file_get_contents(public_path('js/app.js'));

        $this->assertStringContainsString("closest('.d-flex').next('.invalid-feedback')", $invoice);   // the payment message sits after the row of field and buttons
        $this->assertStringContainsString('js-disc-note', $invoice);                                  // the item-discount message is written into the page (novalidate form)
        $this->assertStringContainsString('seeded += e.key', $app);                                   // keys typed before the pop-up opens are appended, not replaced
    }
}
