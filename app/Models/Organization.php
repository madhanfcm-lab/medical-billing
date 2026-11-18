<?php

namespace App\Models;

use App\Enums\Specialty;
use App\Services\PlaceholderDetector;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/** One customer: a clinic or hospital, with its own branches, staff, patients and settings. */
class Organization extends Model
{
    protected $fillable = ['subdomain', 'name', 'max_branches', 'is_active', 'trial_ends_at', 'notes', 'price_per_branch', 'grace_days', 'paid_until'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'trial_ends_at' => 'date', 'paid_until' => 'date', 'price_per_branch' => 'decimal:2'];
    }

    public function branches(): HasMany
    {
        return $this->hasMany(Branch::class)->withoutGlobalScopes();
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class)->withoutGlobalScopes();
    }

    /** Branches that count towards the plan (an inactive branch is free to keep). */
    public function activeBranchCount(): int
    {
        return $this->branches()->where('is_active', true)->count();
    }

    public function canAddBranch(): bool
    {
        return $this->activeBranchCount() < $this->max_branches;
    }

    public function isOnTrial(): bool
    {
        return $this->trial_ends_at !== null && $this->trial_ends_at->gte(today());
    }

    public function specialties(): HasMany
    {
        return $this->hasMany(OrganizationSpecialty::class);
    }

    /** unconfigured | pending_review | confirmed (a clinic created without a specialty is "unconfigured"). */
    public function specialtyState(): string
    {
        return $this->specialty_state ?: 'unconfigured';
    }

    public function primarySpecialty(): ?Specialty
    {
        return $this->primary_specialty ? Specialty::tryFrom($this->primary_specialty) : null;
    }

    /** The untouched "My Clinic" created by migrations: stored flag AND a fresh look at its data (see PlaceholderDetector). */
    public function isPlaceholder(): bool
    {
        return app(PlaceholderDetector::class)->isPlaceholder($this);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(OrganizationPayment::class)->latest('paid_on')->latest('id');
    }

    /** Monthly price of one branch: this customer's own price, else the default. */
    public function pricePerBranch(): string
    {
        return $this->price_per_branch ?? number_format((float) config('clinic.price_per_branch'), 2, '.', '');
    }

    /** What they owe per month at the current number of paid-for branches. */
    public function monthlyAmount(): string
    {
        return from_paise(to_paise($this->pricePerBranch()) * (int) $this->max_branches);
    }

    /** The last day they are covered: what they paid for, else their free trial. Null = never charged (an older install). */
    public function coveredUntil(): ?Carbon
    {
        return $this->paid_until ?? $this->trial_ends_at;
    }

    /**
     * Where this customer stands:
     *  unlimited  never charged (no trial or payment on record), nothing is enforced
     *  trial      inside the free trial      active     paid up
     *  grace      lapsed, still working, shown a reminder for `grace_days`
     *  readonly   lapsed beyond the grace days: they can look and print but not add anything
     *  suspended  switched off by hand
     */
    public function subscriptionState(): string
    {
        if (! $this->is_active) {
            return 'suspended';
        }
        $until = $this->coveredUntil();
        if ($until === null) {
            return 'unlimited';
        }
        if ($until->gte(today())) {
            return $this->paid_until ? 'active' : 'trial';
        }

        return (int) $until->diffInDays(today(), true) <= $this->grace_days ? 'grace' : 'readonly';
    }

    /** Days left (may be negative once lapsed); null when nothing is enforced. */
    public function daysLeft(): ?int
    {
        $until = $this->coveredUntil();

        return $until ? (int) round(today()->diffInDays($until, false)) : null;
    }

    /** Its own web address, e.g. https://alpha.yourapp.com, when a base domain is set up. */
    public function url(): ?string
    {
        $base = config('clinic.base_domain');
        if (! $base || ! $this->subdomain) {
            return null;
        }
        $scheme = parse_url((string) config('app.url'), PHP_URL_SCHEME) ?: 'https';
        $port = parse_url((string) config('app.url'), PHP_URL_PORT);

        return "{$scheme}://{$this->subdomain}.{$base}".($port ? ":{$port}" : '');
    }

    /** Where its public website is: its own address when a base domain is set up, else its name in the path (yourapp.com/harya). */
    public function siteUrl(): ?string
    {
        if ($this->url()) {
            return $this->url();
        }

        return $this->subdomain && config('clinic.path_sites') ? url('/'.$this->subdomain) : null;
    }

    /** Words that cannot be a clinic's address because they belong to the platform. */
    public const RESERVED_SUBDOMAINS = [
        'www', 'app', 'admin', 'api', 'platform', 'mail', 'ftp', 'support', 'help', 'billing', 'status', 'static', 'cdn', 'login', 'start', 'demo', 'test',
        // first words of the platform's own pages and of the files it serves, which a clinic's name in the path must never shadow
        'dashboard', 'patient', 'patients', 'portal', 'invoices', 'payments', 'appointments', 'visits', 'reports', 'settings', 'users', 'logout',
        'about', 'book', 'blog', 'contact', 'gallery', 'team', 'treatments', 'privacy', 'technology', 'brand', 'images', 'css', 'js', 'storage', 'sitemap', 'robots',
    ];
}
