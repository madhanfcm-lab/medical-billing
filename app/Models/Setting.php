<?php

namespace App\Models;

use App\Support\CurrentBranch;
use App\Support\TenantHost;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * Key/value application settings. The whole table is cached as one array
 * and flushed on every write, so reads cost nothing after the first hit.
 */
class Setting extends Model
{
    private const CACHE_KEY = 'app_settings';

    protected $fillable = ['organization_id', 'key', 'value'];

    /** Keys the Settings screen manages, with their defaults. */
    public const DEFAULTS = [
        'hospital_name' => null,   // falls back to the organization's own name (see get())
        'hospital_logo' => null,
        'login_image' => null,
        'brand_accent' => '#C9952B',   // the one brand colour of the website, portal and error pages (see App\Services\BrandAccent)
        'hospital_address' => null,
        'hospital_phone' => null,
        'hospital_email' => null,
        'hospital_gstin' => null,
        'invoice_prefix' => 'INV',
        'receipt_prefix' => 'RCP',
        'patient_prefix' => 'PAT',
        'invoice_footer' => 'Thank you. Get well soon!',

    ];

    /**
     * Which customer's settings to use: the clinic address being browsed, else the signed-in person's. Where nobody is signed in (the login page, scripts) a
     * hospital that runs a single clinic keeps its own name and logo there; with several customers it is neutral.
     */
    public static function organizationId(): ?int
    {
        $current = app(CurrentBranch::class);
        if ($current->filterOrganizationId() !== null) {
            return $current->filterOrganizationId();
        }
        if ($host = app(TenantHost::class)->organization()) {   // a clinic's own address (public site, brand files, login) wins over whoever is signed in
            return $host->id;
        }
        if ($user = auth()->user()) {
            return $user->organization_id;
        }

        return Organization::query()->count() === 1 ? Organization::query()->value('id') : null;
    }

    /** @return array<string, mixed> */
    public static function cached(?int $organizationId = null): array
    {
        $organizationId ??= self::organizationId();
        if ($organizationId === null) {
            return [];
        }

        return Cache::rememberForever(self::cacheKey($organizationId), fn () => self::query()->withoutGlobalScopes()->where('organization_id', $organizationId)->pluck('value', 'key')->all());
    }

    public static function get(string $key, mixed $default = null, ?int $organizationId = null): mixed
    {
        $value = self::cached($organizationId)[$key] ?? null;
        if ($value !== null && $value !== '') {
            return $value;
        }

        // no customer to speak for (e.g. the platform login page): the product name, not someone's clinic
        if ($key === 'hospital_name' && ($organizationId ?? self::organizationId()) === null) {
            return $default ?? config('app.name');
        }

        // a clinic that has not named itself shows its own organization name, never another clinic's brand
        if ($key === 'hospital_name' && $default === null && ($orgId = $organizationId ?? self::organizationId()) !== null) {
            $name = Organization::query()->withoutGlobalScopes()->whereKey($orgId)->value('name');
            if ($name !== null && $name !== '') {
                return $name;
            }
        }

        return $default ?? self::DEFAULTS[$key] ?? null;
    }

    /** @param  array<string, mixed>  $values */
    public static function setMany(array $values, ?int $organizationId = null): void
    {
        $organizationId ??= self::organizationId() ?? app(CurrentBranch::class)->organizationWriteId();

        foreach ($values as $key => $value) {
            self::query()->withoutGlobalScopes()->updateOrCreate(['organization_id' => $organizationId, 'key' => $key], ['value' => $value]);
        }
        Cache::forget(self::cacheKey($organizationId));
    }

    private static function cacheKey(int $organizationId): string
    {
        return self::CACHE_KEY.'_'.$organizationId;
    }
}
