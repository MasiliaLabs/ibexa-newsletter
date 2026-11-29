<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Security;

/**
 * What the person at the keyboard may do with the newsletter of which site. The policies of the module `masilia_newsletter` can carry
 * the limitation "SiteAccess": the role then covers those siteaccesses only. A list belongs to the sites whose `list_id` it is; a person who
 * may manage a site may manage its list.
 *
 * @internal
 */
interface NewsletterAccess
{
    /** Whether the function (`view_subscribers`, `manage_subscribers`, `export_subscribers`, `send`) may be used on this site. */
    public function canSiteAccess(string $siteaccess, string $function): bool;

    /** @return list<string>|null The sites it may be used on; null when the role has no limitation (every site, and the lists of no site) */
    public function allowedSiteAccesses(string $function): ?array;

    /** Whether it may be used on this list: one of its sites is allowed (a list that no site has is for an unlimited role only). */
    public function canList(string $list, string $function): bool;

    /** @return list<string>|null The lists it may be used on; null when there is no limitation */
    public function allowedLists(string $function): ?array;

    /** Whether the role has no limitation of site for this function. */
    public function unrestricted(string $function): bool;
}
