<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Campaign;

use Masilia\IbexaNewsletter\Settings\NewsletterSettingsProvider;

/**
 * The list of each site, read in the scope of its siteaccess (its own `list_id`, else its group's, else "default").
 *
 * @internal
 */
final class ScopedSiteLists implements SiteLists
{
    /** @var array<string, string>|null */
    private ?array $map = null;

    public function __construct(
        private readonly SiteAccessChoices $siteAccesses,
        private readonly ScopeRunner $scope,
        private readonly NewsletterSettingsProvider $settings,
    ) {
    }

    public function listOf(string $siteaccess): ?string
    {
        return $this->map()[$siteaccess] ?? null;
    }

    public function fallbackOf(string $siteaccess): ?string
    {
        return in_array($siteaccess, $this->siteAccesses->names(), true) ? $this->scope->run($siteaccess, fn (): string => $this->settings->configuredListId()) : null;
    }

    public function sitesOf(string $list): array
    {
        return array_keys(array_filter($this->map(), static fn (string $id): bool => $id === $list));
    }

    /** @return array<string, string> */
    private function map(): array
    {
        if ($this->map === null) {
            $this->map = [];
            foreach ($this->siteAccesses->names() as $name) {
                $this->map[$name] = $this->scope->run($name, fn (): string => $this->settings->settings()->listId);
            }
        }

        return $this->map;
    }
}
