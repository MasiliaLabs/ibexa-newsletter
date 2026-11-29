<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Security;

use Ibexa\Contracts\Core\Repository\PermissionResolver;
use Ibexa\Core\MVC\Symfony\SiteAccess\SiteAccessServiceInterface;
use Masilia\IbexaNewsletter\Campaign\SiteAccessChoices;
use Masilia\IbexaNewsletter\Campaign\SiteLists;
use Throwable;

/**
 * The rights of the current user, from Ibexa's own permission resolver: the limitation "SiteAccess" of a policy is evaluated on the
 * siteaccess itself (the way Ibexa does for user/login), so that the role editor of the admin offers and fills it as it does anywhere.
 *
 * @internal
 */
final readonly class IbexaNewsletterAccess implements NewsletterAccess
{
    private const string MODULE = 'masilia_newsletter';

    public function __construct(
        private PermissionResolver $permissions,
        private SiteAccessServiceInterface $siteAccesses,
        private SiteAccessChoices $choices,
        private SiteLists $lists,
    ) {
    }

    public function unrestricted(string $function): bool
    {
        return $this->permissions->hasAccess(self::MODULE, $function) === true;
    }

    public function canSiteAccess(string $siteaccess, string $function): bool
    {
        if ($this->unrestricted($function)) {
            return true;
        }
        try {
            return $this->permissions->canUser(self::MODULE, $function, $this->siteAccesses->get($siteaccess));
        } catch (Throwable) {
            return false;
        }
    }

    public function allowedSiteAccesses(string $function): ?array
    {
        if ($this->unrestricted($function)) {
            return null;
        }

        return array_values(array_filter($this->choices->names(), fn (string $name): bool => $this->canSiteAccess($name, $function)));
    }

    public function canList(string $list, string $function): bool
    {
        $allowed = $this->allowedLists($function);

        return $allowed === null || in_array($list, $allowed, true);
    }

    public function allowedLists(string $function): ?array
    {
        $sites = $this->allowedSiteAccesses($function);
        if ($sites === null) {
            return null;
        }
        $lists = [];
        foreach ($sites as $site) {
            $list = $this->lists->listOf($site);
            if ($list !== null) {
                $lists[$list] = $list;
            }
        }

        return array_values($lists);
    }
}
