<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Tests\Support;

use Masilia\IbexaNewsletter\Campaign\SiteLists;

/** The list of each site, given by the test. */
final readonly class FakeSiteLists implements SiteLists
{
    /**
     * @param array<string, string> $map       The list of each siteaccess
     * @param array<string, string> $fallbacks What the settings name for a siteaccess (the list it falls back to), the map's by default
     */
    public function __construct(private array $map = ['site' => 'fr', 'site_fr' => 'fr'], private array $fallbacks = [])
    {
    }

    public function listOf(string $siteaccess): ?string
    {
        return $this->map[$siteaccess] ?? null;
    }

    public function fallbackOf(string $siteaccess): ?string
    {
        return $this->fallbacks[$siteaccess] ?? $this->map[$siteaccess] ?? null;
    }

    public function sitesOf(string $list): array
    {
        return array_keys(array_filter($this->map, static fn (string $id): bool => $id === $list));
    }
}
