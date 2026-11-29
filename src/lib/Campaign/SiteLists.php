<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Campaign;

/**
 * Which list each site has: the `list_id` of its siteaccess. A campaign is a campaign of a site and goes to the list of that site; the
 * sites that give the same identifier share their list.
 *
 * @internal
 */
interface SiteLists
{
    /** @return string|null The list of the siteaccess (null: it is not one of the sites offered) */
    public function listOf(string $siteaccess): ?string;

    /** @return string|null The list the siteaccess falls back to when it is linked to none: what its `list_id` setting names */
    public function fallbackOf(string $siteaccess): ?string;

    /** @return list<string> The siteaccesses whose list it is */
    public function sitesOf(string $list): array;
}
