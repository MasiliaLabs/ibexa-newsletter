<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Campaign;

/**
 * Where a site starts: its scheme, host and language prefix, as Ibexa knows them for the siteaccess. A worker has no request to take
 * them from, and the site that serves the campaign is not the admin the person works in.
 *
 * @internal
 */
interface SiteBase
{
    /** @return string For example "https://example.org/fr": no slash at the end */
    public function for(string $siteaccess): string;
}
