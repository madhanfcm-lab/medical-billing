<?php

namespace Tests\Concerns;

use App\Models\Organization;

/**
 * A clinic's website answers only under the clinic's own address (yourapp.com/clinic-name): the bare address is Coming soon and
 * an address that names no clinic is a 404. Tests that describe "the clinic's website" give the first clinic a name and have
 * every public-site path they ask for sent under it, so they keep reading naturally (get('/treatments')).
 */
trait UsesClinicAddress
{
    protected string $clinicSlug = 'my-clinic';

    protected function setUpUsesClinicAddress(): void
    {
        Organization::query()->orderBy('id')->firstOrFail()->forceFill(['subdomain' => $this->clinicSlug])->save();
    }

    /** A URL on the clinic's own address, as the pages generate it. */
    protected function clinicUrl(string $path = '/'): string
    {
        return url('/'.$this->clinicSlug.($path === '/' ? '' : $path));
    }

    /** A picture address as a clinic page prints it (the clinic name stays in the path; the route still resolves because the name is stripped before routing). */
    protected function clinicMedia(?string $url): string
    {
        return preg_replace('#^(https?://[^/]+)/#', '$1/'.$this->clinicSlug.'/', (string) $url);
    }

    /** True for the public website's own paths (and the patient portal's), never for staff screens. */
    protected function isClinicSitePath(string $path): bool
    {
        return (bool) preg_match('#^/(about|treatments(/[a-z0-9-]+)?|team(/[a-z0-9-]+)?|technology|patient-resources|gallery|contact|blog(/[a-z0-9-]+)?|book|privacy|sitemap\.xml|robots\.txt|enquiry|track|patient(/.*)?|branches/(?!create$|\d+(/|$))[a-z0-9-]+|locations/[a-z0-9-]+)?$#', $path);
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
