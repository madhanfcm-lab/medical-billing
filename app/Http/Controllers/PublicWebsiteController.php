<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\WebsitePhoto;
use App\Services\EnquiryService;
use App\Services\WebsiteContent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** The clinic's public website. Everything it shows comes from the system itself (see WebsiteContent). */
class PublicWebsiteController extends Controller
{
    public function home(): View
    {
        $site = new WebsiteContent;   // one per request: it never carries one clinic's data into another's page

        return view('website.home', ['site' => $site, 'treatments' => $site->treatments()->take(6), 'photos' => $site->photos()->take(8)]);
    }

    public function about(): View
    {
        $site = new WebsiteContent;   // one per request: it never carries one clinic's data into another's page

        return view('website.about', ['site' => $site]);
    }

    public function treatments(): View
    {
        $site = new WebsiteContent;   // one per request: it never carries one clinic's data into another's page

        return view('website.treatments', ['site' => $site, 'treatments' => $site->treatments()]);
    }

    public function treatment(string $slug): View
    {
        $site = new WebsiteContent;   // one per request: it never carries one clinic's data into another's page
        $treatment = $site->treatment($slug) ?? abort(404);
        $faqs = collect($site->starterTreatments())->firstWhere('title', $treatment->title)['faqs'] ?? [];

        return view('website.treatment', ['site' => $site, 'treatment' => $treatment, 'faqs' => $faqs, 'related' => $site->treatments()->reject(fn ($t) => $t->slug === $slug)->take(3)]);
    }

    public function doctors(): View
    {
        $site = new WebsiteContent;   // one per request: it never carries one clinic's data into another's page

        return view('website.doctors', ['site' => $site]);
    }

    public function doctor(string $slug): View
    {
        $site = new WebsiteContent;   // one per request: it never carries one clinic's data into another's page
        $doctor = $site->doctor($slug) ?? abort(404);

        return view('website.doctor', ['site' => $site, 'd' => $doctor, 'others' => $site->doctors()->reject(fn ($x) => $x->id === $doctor->id)]);
    }

    public function technology(): View
    {
        return view('website.technology', ['site' => new WebsiteContent]);   // one per request: it never carries one clinic's data into another's page
    }

    public function resources(): View
    {
        return view('website.resources', ['site' => new WebsiteContent]);   // one per request: it never carries one clinic's data into another's page
    }

    public function gallery(): View
    {
        $site = new WebsiteContent;   // one per request: it never carries one clinic's data into another's page
        $photos = $site->photos();
        abort_if($photos->isEmpty(), 404);

        return view('website.gallery', ['site' => $site, 'photos' => $photos, 'categories' => collect(WebsitePhoto::CATEGORIES)->only($photos->pluck('category')->unique()->all())]);
    }

    public function contact(): View
    {
        $site = new WebsiteContent;   // one per request: it never carries one clinic's data into another's page

        return view('website.contact', ['site' => $site]);
    }

    /**
     * An enquiry from the website. It is saved for the front desk (Enquiries in the system), who ring the person back and book
     * the appointment: nobody becomes a patient or takes up a doctor's slot until staff have spoken to them.
     */
    public function enquiry(Request $request, EnquiryService $enquiries): JsonResponse|RedirectResponse
    {
        $site = new WebsiteContent;   // one per request: it never carries one clinic's data into another's page
        $slots = array_keys(config('website.time_slots'));
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'phone' => ['required', 'string', 'regex:/^[6-9]\d{9}$/'],
            'email' => ['nullable', 'email', 'max:120'],
            'branch_id' => ['nullable', 'integer'],
            'treatment' => ['nullable', 'string', 'max:150'],
            'preferred_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
            'time_slot' => ['nullable', 'string', 'in:'.implode(',', $slots)],
            'message' => ['nullable', 'string', 'max:1000'],
            'consent' => ['accepted'],
            'company' => ['nullable', 'string', 'max:100'],   // a hidden field only robots fill in
        ], [
            'name.required' => 'Please tell us your name.',
            'consent.accepted' => 'Please tick the box to let us use your details to contact you.',
            'phone.regex' => 'Please enter a valid 10-digit mobile number.',
            'preferred_date.after_or_equal' => 'Please choose today or a later date.',
            'preferred_date.date_format' => 'Please choose the date from the calendar.',
        ]);

        // A robot: say thanks and save nothing, so it learns nothing.
        if (filled($data['company'] ?? null)) {
            return $this->thanks($request, $site, $data['name']);
        }

        $branches = Branch::query()->withoutGlobalScope('organization')->where('organization_id', $site->organizationId())->where('is_active', true)->orderBy('id');
        $branch = (clone $branches)->find($data['branch_id'] ?? 0) ?? $branches->first();

        if (! $branch) {
            $message = 'Online enquiries are not available right now. Please call us.';

            return $request->expectsJson() ? response()->json(['success' => false, 'message' => $message], 422) : $this->backOr($request, 'site.book')->withErrors(['name' => $message])->withInput();
        }

        $enquiry = $enquiries->capture($data, $branch, 'website', $request->ip());

        return $this->thanks($request, $site, $data['name'], $branch->name, 'REQ-'.str_pad((string) $enquiry->id, 5, '0', STR_PAD_LEFT));
    }

    public function location(string $slug): View
    {
        $site = new WebsiteContent;   // one per request: it never carries one clinic's data into another's page
        $card = $site->location($slug) ?? abort(404);

        return view('website.location', ['site' => $site, 'c' => $card, 'treatments' => $site->treatments()->take(6)]);
    }

    public function blog(): View
    {
        $site = new WebsiteContent;   // one per request: it never carries one clinic's data into another's page

        return view('website.blog', ['site' => $site, 'articles' => $site->articles()]);
    }

    public function article(string $slug): View
    {
        $site = new WebsiteContent;   // one per request: it never carries one clinic's data into another's page
        $article = $site->article($slug) ?? abort(404);

        return view('website.article', ['site' => $site, 'article' => $article, 'more' => $site->articles()->reject(fn ($a) => $a->id === $article->id)->take(3)]);
    }

    public function book(): View
    {
        return view('website.book', ['site' => new WebsiteContent]);   // one per request: it never carries one clinic's data into another's page
    }

    public function privacy(): View
    {
        return view('website.privacy', ['site' => new WebsiteContent]);   // one per request: it never carries one clinic's data into another's page
    }

    public function sitemap(): Response
    {
        $site = new WebsiteContent;   // one per request: it never carries one clinic's data into another's page
        $now = now()->toDateString();
        $urls = collect([['/', $now, '1.0'], ['/about', $now, '0.6'], ['/treatments', $now, '0.9'], ['/contact', $now, '0.8'], ['/technology', $now, '0.5'], ['/patient-resources', $now, '0.6'], ['/book', $now, '0.9'], ['/privacy', null, '0.2']]);
        if ($site->doctors()->isNotEmpty()) {
            $urls->push(['/team', $now, '0.7']);   // an empty Team page is not worth indexing
        }
        $site->doctors()->each(fn ($d) => $urls->push(['/team/'.Str::slug($d->name), $now, '0.6']));
        if ($site->photos()->isNotEmpty()) {
            $urls->push(['/gallery', $now, '0.4']);
        }
        foreach ($site->branchCards() as $c) {
            $urls->push(['/branches/'.$c['slug'], $now, '0.9']);
        }
        $site->treatments()->each(fn ($t) => $urls->push(['/treatments/'.$t->slug, optional($t->updated_at)->toDateString() ?? $now, '0.8']));
        if ($site->articles()->isNotEmpty()) {
            $urls->push(['/blog', $site->articles()->first()->updated_at->toDateString(), '0.6']);
            $site->articles()->each(fn ($a) => $urls->push(['/blog/'.$a->slug, $a->updated_at->toDateString(), '0.7']));
        }

        $xml = '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'
            .$urls->map(fn ($u) => '<url><loc>'.e(url($u[0])).'</loc>'.($u[1] ? '<lastmod>'.$u[1].'</lastmod>' : '').'<priority>'.$u[2].'</priority></url>')->implode('').'</urlset>';

        return response($xml, 200, ['Content-Type' => 'application/xml']);
    }

    /** Public pages are open to search engines; the staff system and everything behind a sign-in are not. */
    public function robots(): Response
    {
        $text = "User-agent: *\nAllow: /\n"
            .collect(['admin', 'login', 'register', 'dashboard', 'platform', 'track', 'enquiry', 'enquiries', 'patients', 'invoices', 'settings', 'website', 'users'])->map(fn ($p) => "Disallow: /{$p}")->implode("\n")
            .(app(\App\Support\TenantHost::class)->organization() ? "\n\nSitemap: ".url('/sitemap.xml')."\n" : "\n");

        return response($text, 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    private function thanks(Request $request, WebsiteContent $site, string $name, ?string $branch = null, ?string $reference = null): JsonResponse|RedirectResponse
    {
        $first = Str::of($name)->trim()->before(' ')->toString();
        $message = "Thank you, {$first}. We have received your appointment request".($branch ? " for {$branch}" : '').($reference ? " (reference {$reference})" : '').'. It is not confirmed yet: we will call you to agree a time.';

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'reference' => $reference, 'message' => $message, 'whatsapp_url' => $site->whatsapp() ? 'https://wa.me/'.$site->whatsapp().'?text='.rawurlencode("Hello, I just sent an enquiry on your website. My name is {$name}.") : null]);
        }

        return $this->backOr($request, 'site.book')->with('enquiry_sent', $message);
    }
}
