<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Campaign;

/**
 * The sites that the siteaccesses of the newsletter belong to: a site has its languages under it (site, site_fr, site_ar), and a list belongs
 * to a site. Without the registry of sites each siteaccess is a site of its own.
 *
 * @internal
 */
interface SiteGroups
{
    /** @return list<array{site: string, name: string, siteaccesses: list<string>}> The sites, with the siteaccesses of the newsletter that they hold */
    public function groups(): array;

    /** @return string|null The identifier of the site that holds the siteaccess (null: not one of the siteaccesses of the newsletter) */
    public function siteOf(string $siteaccess): ?string;

    /** @return list<string> The siteaccesses of a site (none for a site that is not known) */
    public function siteaccessesOf(string $site): array;
}
