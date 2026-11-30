<?php

namespace Tests\Concerns;

use App\Models\Organization;

/**
 * The patient portal answers only under a clinic's own address (yourapp.com/clinic-name/patient): the bare address is the company website
 * and an address that names no clinic is a 404. Tests of the portal give the first clinic a name and have every portal path
 * they ask for sent under it, so they keep reading naturally (get('/patient/login')).
 */
trait UsesClinicAddress
{
    protected string $clinicSlug = 'my-clinic';

    protected function setUpUsesClinicAddress(): void
    {
        Organization::query()->orderBy('id')->firstOrFail()->forceFill(['subdomain' => $this->clinicSlug])->save();
    }

    /** True for the patient portal's paths, which answer only under a clinic's own address; never for staff screens. */
    protected function isClinicSitePath(string $path): bool
    {
        return (bool) preg_match('#^/patient(/.*)?$#', $path);
    }

    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        if (is_string($uri) && str_starts_with($uri, '/') && ! str_starts_with($uri, '/'.$this->clinicSlug.'/') && $uri !== '/'.$this->clinicSlug) {
            [$path, $query] = array_pad(explode('?', $uri, 2), 2, null);
            if ($this->isClinicSitePath($path)) {
                $uri = '/'.$this->clinicSlug.($path === '/' ? '' : $path).($query !== null ? '?'.$query : '');
            }
        }

        return parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
    }
}
