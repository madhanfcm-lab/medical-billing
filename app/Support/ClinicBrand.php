<?php

namespace App\Support;

use App\Models\Branch;
use App\Models\Setting;

/**
 * What the patient portal and the sign-in pages print about a clinic: its name, phone and logo, read from the clinic's own
 * settings (hospital_name, hospital_phone, hospital_logo). The accent colour comes from App\Services\BrandAccent.
 */
class ClinicBrand
{
    private readonly int $orgId;

    /**
     * @param  int|null  $organizationId  null for the public sign-in pages (resolved from the address). An address that names no
     *                                    clinic is a 404: it never falls back to "the first clinic".
     */
    public function __construct(?int $organizationId = null)
    {
        $orgId = $organizationId ?? app(TenantHost::class)->organization()?->id;
        abort_if($orgId === null, 404, 'There is no clinic at this address.');
        $this->orgId = $orgId;
    }

    public function organizationId(): int
    {
        return $this->orgId;
    }

    /** The clinic's name (hospital_name, which falls back to the organization's own name). */
    public function name(): string
    {
        return (string) Setting::get('hospital_name', null, $this->orgId);
    }

    /** The clinic's phone: hospital_phone, else its first active branch's phone, else null. */
    public function phone(): ?string
    {
        $phone = Setting::get('hospital_phone', null, $this->orgId);
        if (filled($phone)) {
            return (string) $phone;
        }
        $branch = Branch::query()->withoutGlobalScope('organization')->where('organization_id', $this->orgId)->where('is_active', true)
            ->whereNotNull('phone')->where('phone', '!=', '')->orderBy('id')->first();

        return $branch?->phone;
    }
}
