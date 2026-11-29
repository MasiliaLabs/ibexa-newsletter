<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Tests\Support;

use Masilia\IbexaNewsletter\Campaign\SiteLists;
use Masilia\IbexaNewsletter\Security\NewsletterAccess;

/** What a role may do, given by the test: the siteaccesses it covers (null: no limitation), the same for every function. */
final readonly class FakeAccess implements NewsletterAccess
{
    /** @param list<string>|null $sites */
    public function __construct(
        private ?array $sites = null,
        private SiteLists $lists = new FakeSiteLists(),
    ) {
    }

    public function unrestricted(string $function): bool
    {
        return $this->sites === null;
    }

    public function canSiteAccess(string $siteaccess, string $function): bool
    {
        return $this->sites === null || in_array($siteaccess, $this->sites, true);
    }

    public function allowedSiteAccesses(string $function): ?array
    {
        return $this->sites;
    }

    public function canList(string $list, string $function): bool
    {
        $allowed = $this->allowedLists($function);

        return $allowed === null || in_array($list, $allowed, true);
    }

    public function allowedLists(string $function): ?array
    {
        if ($this->sites === null) {
            return null;
        }
        $lists = [];
        foreach ($this->sites as $site) {
            if (($list = $this->lists->listOf($site)) !== null) {
                $lists[$list] = $list;
            }
        }

        return array_values($lists);
    }
}
