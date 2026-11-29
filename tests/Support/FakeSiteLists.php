<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Tests\Support;

use Masilia\IbexaNewsletter\Campaign\SiteLists;

/** The list of each site, given by the test. */
final readonly class FakeSiteLists implements SiteLists
{
    /** @param array<string, string> $map The list of each siteaccess */
    public function __construct(private array $map = ['site' => 'fr', 'site_fr' => 'fr'])
    {
    }

    public function listOf(string $siteaccess): ?string
    {
        return $this->map[$siteaccess] ?? null;
    }

    public function sitesOf(string $list): array
    {
        return array_keys(array_filter($this->map, static fn (string $id): bool => $id === $list));
    }
}
