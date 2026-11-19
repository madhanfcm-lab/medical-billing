<?php

namespace App\Services;

use App\Enums\Specialty;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\Organization;
use App\Models\Setting;
use App\Models\WebsiteArticle;
use App\Models\WebsiteCase;
use App\Models\WebsitePhoto;
use App\Models\WebsiteTreatment;
use App\Support\OpeningHours;
use App\Support\SiteImages;
use App\Support\TenantHost;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Everything the public website shows, gathered in one place: the clinic's settings, its branches, its doctors, the
 * treatment pages and the gallery. Nothing here is written into the page itself, so what appears is what the clinic has
 * entered in the system. Where the clinic has not entered something yet, the page leaves it out (or uses the starter text
 * in config/website.php) rather than inventing it.
 */
class WebsiteContent
{
    private readonly int $orgId;

    /** What a visitor may ever be given about a doctor. Fee, phone, login and audit columns are deliberately not loaded. */
    private const PUBLIC_DOCTOR_COLUMNS = ['id', 'organization_id', 'department_id', 'name', 'specialization', 'qualifications', 'languages', 'bio', 'experience_years', 'photo_path', 'show_on_website', 'website_order', 'is_active'];

    /** @var array<string, mixed> */
    private array $memo = [];

    /**
     * @param  int|null  $organizationId  null for the public site (resolved from the address); the admin screens pass their own clinic.
     *                                    An address that names no clinic is a 404: it never falls back to "the first clinic".
     */
    public function __construct(?int $organizationId = null)
    {
        $orgId = $organizationId ?? app(TenantHost::class)->organization()?->id;
        abort_if($orgId === null, 404, 'There is no clinic at this address.');
        $this->orgId = $orgId;
    }

    /** The signed-in staff member's own clinic. No signed-in clinic is a 404, never "the first clinic". */
    public static function forCurrentClinic(): self
    {
        return new self(app(\App\Support\CurrentBranch::class)->filterOrganizationId());
    }

    // ---- specialty wording ----------------------------------------------------------------------------------------------

    /**
     * Whose starter content this clinic's website uses: its primary specialty. A clinic with none yet gets the neutral General Medicine
     * wording. An existing clinic that is still waiting for its specialty review and has Dental switched on keeps showing the dental
     * starter text its public site has always shown (nothing public changes before a super admin has decided).
     */
    public function specialty(): Specialty
    {
        return $this->memo['specialty'] ??= $this->resolveSpecialty();
    }

    private function resolveSpecialty(): Specialty
    {
        $org = Organization::query()->find($this->orgId);
        if ($org === null) {
            return Specialty::GeneralMedicine;
        }
        if ($org->specialtyState() === SpecialtyService::STATE_PENDING && app(SpecialtyService::class)->isEnabled($org, Specialty::Dental)) {
            return Specialty::Dental;
        }

        return $org->primarySpecialty() ?? Specialty::GeneralMedicine;
    }

    /** The specialty preset's website block (config/specialty_presets/<specialty>.php), or []. @return array<string, mixed> */
    public function preset(): array
    {
        return (array) config('specialty_presets.'.$this->specialty()->value.'.website', []);
    }

    /** A list or block of starter wording: the specialty's own, else the neutral one in config/website.php. */
    public function copy(string $key): mixed
    {
        return $this->preset()[$key] ?? config('website.'.$key);
    }

    /** One wording term ("dentist", "dental clinic"...): the specialty's own, else the neutral one. */
    public function term(string $key): string
    {
        return (string) (($this->preset()['terms'] ?? [])[$key] ?? config('website.terms.'.$key, ''));
    }

    /** The schema.org type for the JSON-LD (Dentist, Physiotherapy, Optician, Dermatology, MedicalClinic...). */
    public function schemaType(): string
    {
        return (string) ($this->preset()['schema_type'] ?? config('website.schema_type', 'MedicalClinic'));
    }

    /** " in Chennai" when the clinic has said where it is, else "": so no heading ever says "in " with nothing after it. */
    public function inLocation(): string
    {
        return $this->text('location') !== '' ? ' in '.$this->text('location') : '';
    }

    /** " in Kundrathur" (the town part only), or "". */
    public function inArea(): string
    {
        return $this->area() !== '' ? ' in '.$this->area() : '';
    }

    /** ", Kundrathur" (the town part only), or "": for titles like "Book an appointment | Name, Town". */
    public function commaArea(): string
    {
        return $this->area() !== '' ? ', '.$this->area() : '';
    }

    /** A term split in two for headings that set the last words in the serif face: ["Smile", "transformations"]. @return array{0: string, 1: string} */
    public function termSplit(string $key): array
    {
        $text = $this->term($key);
        $first = Str::before($text, ' ');

        return $first === $text ? ['', $text] : [$first, Str::after($text, ' ')];
    }

    /** The starter treatment pages of the clinic's specialty (what the "load starter treatments" button copies). @return list<array<string, mixed>> */
    public function starterTreatments(): array
    {
        return array_values((array) $this->copy('treatments'));
    }

    public function organizationId(): int
    {
        return $this->orgId;
    }

    public function setting(string $key): mixed
    {
        $value = Setting::get($key, null, $this->orgId);

        return $value === '' ? null : $value;
    }

    /** Text for a setting, or the standard wording from config/website.php until the clinic writes its own. */
    public function text(string $key): string
    {
        return (string) ($this->setting('site_'.$key) ?? $this->preset()[$key] ?? config('website.defaults.'.$key));
    }

    /**
     * The clinic's name as the public website prints it: the website name (site_name) when the clinic has set one, else the
     * clinic name (hospital_name). Invoices, receipts, reports and the staff screens keep using hospital_name only.
     */
    public function name(): string
    {
        return (string) ($this->setting('site_name') ?? $this->setting('hospital_name'));
    }

    /** @return Collection<int, Branch> */
    public function branches(): Collection
    {
        return $this->memo['branches'] ??= Branch::query()->withoutGlobalScope('organization')->where('organization_id', $this->orgId)->where('is_active', true)->where('show_on_website', true)->orderBy('id')->get();
    }

    /** @return Collection<int, Doctor> */
    public function doctors(): Collection
    {
        return $this->memo['doctors'] ??= Doctor::query()->withoutGlobalScope('organization')->select(self::PUBLIC_DOCTOR_COLUMNS)->with('department')->where('organization_id', $this->orgId)->where('is_active', true)
            ->where('show_on_website', true)->orderBy('website_order')->orderBy('name')->get();
    }

    /**
     * The treatment pages: the clinic's own, or the starter text until it writes its own.
     *
     * @return Collection<int, object>
     */
    public function treatments(): Collection
    {
        return $this->memo['treatments'] ??= $this->loadTreatments();
    }

    /** @return Collection<int, object> */
    private function loadTreatments(): Collection
    {
        $own = WebsiteTreatment::query()->withoutGlobalScope('organization')->where('organization_id', $this->orgId)->active()->ordered()->get();

        if ($own->isNotEmpty()) {
            return $own->map(fn (WebsiteTreatment $t) => (object) [
                'slug' => $t->slug, 'title' => $t->title, 'icon' => $t->icon, 'tag' => $t->tag, 'summary' => $t->summary, 'body' => $t->body,
                'category' => $t->category, 'benefits' => $t->benefits ?? [], 'image' => SiteImages::url($t->image_path), 'seo_title' => $t->seo_title, 'seo_description' => $t->seo_description, 'updated_at' => $t->updated_at,
            ]);
        }

        return collect($this->starterTreatments())->map(fn (array $t) => (object) [
            'slug' => Str::slug($t['title']), 'title' => $t['title'], 'icon' => $t['icon'], 'tag' => $t['tag'] ?? null, 'summary' => $t['text'], 'body' => $t['body'] ?? null,
            'category' => $t['category'] ?? null, 'benefits' => $t['benefits'] ?? [], 'image' => null, 'seo_title' => null, 'seo_description' => null, 'updated_at' => null,
        ]);
    }

    public function treatment(string $slug): ?object
    {
        return $this->treatments()->firstWhere('slug', $slug);
    }

    public function doctor(string $slug): ?Doctor
    {
        return $this->doctors()->first(fn (Doctor $d) => Str::slug($d->name) === $slug);
    }

    /** @return Collection<int, WebsitePhoto> */
    public function photos(?string $category = null): Collection
    {
        $own = $this->memo['photos'] ??= WebsitePhoto::query()->withoutGlobalScope('organization')->where('organization_id', $this->orgId)->active()->orderBy('sort_order')->orderByDesc('id')->get();

        return $category ? $own->where('category', $category)->values() : $own;
    }

    /** The home page picture uploaded under Website → Content, or null. */
    public function heroImage(): ?string
    {
        return SiteImages::url($this->setting('site_hero_image'));
    }

    /** Real "patients treated" number typed by the clinic, or null. */
    public function patientsTreated(): ?int
    {
        return (int) $this->setting('site_patients_treated') ?: null;
    }

    public function acceptsInsurance(): bool
    {
        return (string) $this->setting('site_insurance') === '1';
    }

    /** Before-and-after smiles with consent. @return Collection<int, \App\Models\WebsiteCase> */
    public function cases(): Collection
    {
        return $this->memo['cases'] ??= WebsiteCase::query()->withoutGlobalScope('organization')->where('organization_id', $this->orgId)->live()->get();
    }

    /** The About picture uploaded under Website → Content, or null. */
    public function aboutImage(): ?string
    {
        return SiteImages::url($this->setting('site_about_image'));
    }

    /** "Kundrathur" from "Kundrathur, Chennai": the area people search for. */
    public function area(): string
    {
        return trim(Str::before($this->text('location'), ','));
    }

    /**
     * The rating to show: the one typed on Website → Content, else what Google last told us. Null when there is neither, so
     * nothing is ever shown that the clinic has not got.
     *
     * @return array{value: float, count: int, source: string}|null
     */
    public function rating(): ?array
    {
        if ($this->setting('site_rating_value') && $this->setting('site_rating_count')) {
            return ['value' => (float) $this->setting('site_rating_value'), 'count' => (int) $this->setting('site_rating_count'), 'source' => 'Google'];
        }
        $g = GooglePlaces::cached($this->orgId);

        return ! empty($g['rating']) && ! empty($g['count']) ? ['value' => (float) $g['rating'], 'count' => (int) $g['count'], 'source' => 'Google'] : null;
    }

    /** Reviews Google provided (never typed in by hand), most helpful first. @return list<array<string, mixed>> */
    public function reviews(): array
    {
        return collect(GooglePlaces::cached($this->orgId)['reviews'] ?? [])->filter(fn ($r) => ($r['rating'] ?? 0) >= 4)->take(6)->values()->all();
    }

    /** Where "see us on Google" goes. */
    public function googleUrl(): string
    {
        return $this->setting('site_review_url') ?: (GooglePlaces::cached($this->orgId)['url'] ?? null)
            ?: 'https://www.google.com/maps/search/?api=1&query='.rawurlencode($this->name().' '.$this->text('location'));
    }

    /** @return Collection<int, WebsiteArticle> */
    public function articles(?int $limit = null): Collection
    {
        $all = $this->memo['articles'] ??= $this->loadArticles();

        return $limit ? $all->take($limit)->values() : $all;
    }

    /** @return Collection<int, WebsiteArticle> */
    private function loadArticles(): Collection
    {
        return WebsiteArticle::query()->withoutGlobalScope('organization')->where('organization_id', $this->orgId)->live()->orderByDesc('published_at')->orderByDesc('id')->get();
    }

    /** The technology and hygiene text typed under Website → Content (empty when there is none). */
    public function technology(): string
    {
        return (string) $this->setting('site_technology');
    }

    public function article(string $slug): ?WebsiteArticle
    {
        return $this->articles()->firstWhere('slug', $slug);
    }

    /** One branch's card by its web address. @return array<string, mixed>|null */
    public function location(string $slug): ?array
    {
        return collect($this->branchCards())->firstWhere('slug', $slug);
    }

    /** The WhatsApp number (digits), or null when the clinic has not entered one. */
    public function whatsapp(): ?string
    {
        $number = preg_replace('/\D+/', '', (string) ($this->setting('site_whatsapp') ?? $this->branches()->first()?->whatsapp ?? $this->branches()->first()?->phone));

        return $number ?: null;
    }

    /** The main phone number, or null when the clinic has not entered one. */
    public function phone(): ?string
    {
        return $this->setting('site_public_phone') ?? $this->branches()->first()?->phone;
    }

    /**
     * What each branch card needs, worked out from the branch itself: its own address, phone, hours and facilities, with the
     * clinic's general hours / WhatsApp as the fallback, and the links to call, message and get directions.
     *
     * @return list<array<string, mixed>>
     */
    public function branchCards(): array
    {
        return $this->branches()->values()->map(function (Branch $b) {
            $phone = $b->phone ?: $this->phone();
            $digits = preg_replace('/\D+/', '', (string) $phone);
            $wa = preg_replace('/\D+/', '', (string) ($b->whatsapp ?: $this->setting('site_whatsapp') ?: $phone));
            $where = trim($this->name().' '.$b->name.' '.$b->address);

            return [
                'id' => $b->id, 'slug' => $b->slug, 'name' => $b->name, 'address' => $b->address, 'lat' => $b->latitude, 'lng' => $b->longitude, 'about' => $b->about, 'areas' => $b->areas,
                'seo_title' => $b->seo_title, 'seo_description' => $b->seo_description, 'url' => route('site.location', $b->slug), 'landmark' => $b->landmark, 'phone' => $phone, 'digits' => $digits,
                'wa' => $wa, 'email' => $b->email, 'hours' => $b->hours ?: [], 'open_now' => OpeningHours::isOpen($b->hours ?: []), 'facilities' => $b->facilities ?: [],
                'photo' => SiteImages::url($b->photo_path), 'photo_srcset' => SiteImages::srcset($b->photo_path), 'embed' => 'https://www.google.com/maps?q='.rawurlencode($where).'&output=embed',
                'directions' => $b->maps_url ?: 'https://www.google.com/maps/search/?api=1&query='.rawurlencode($where),
            ];
        })->all();
    }

    /** "two", "three"… for a count, so the page can say "two branches" without it being typed in. */
    public static function word(int $n): string
    {
        return ['zero', 'one', 'two', 'three', 'four', 'five', 'six', 'seven', 'eight', 'nine', 'ten'][$n] ?? (string) $n;
    }
}
