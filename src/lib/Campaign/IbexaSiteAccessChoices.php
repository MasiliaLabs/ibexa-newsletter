<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Campaign;

use Ibexa\Core\MVC\Symfony\SiteAccess\SiteAccessServiceInterface;
use Ibexa\Core\MVC\Symfony\SiteAccessGroup;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * @internal
 */
final readonly class IbexaSiteAccessChoices implements SiteAccessChoices
{
    public function __construct(
        private SiteAccessServiceInterface $siteAccesses,
        #[Autowire(param: 'admin_group_name')]
        private string $adminGroup,
    ) {
    }

    public function names(): array
    {
        $names = [];
        foreach ($this->siteAccesses->getAll() as $siteAccess) {
            if (!in_array($this->adminGroup, array_map(static fn (SiteAccessGroup $group): string => $group->getName(), $siteAccess->groups), true)) {
                $names[] = $siteAccess->name;
            }
        }
        sort($names);

        return $names;
    }
}
