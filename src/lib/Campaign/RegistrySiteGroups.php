<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Campaign;

use Masilia\Contracts\IbexaSites\SiteRegistry;

/**
 * The sites of the registry of `masilia/ibexa-sites` (it is only suggested): the siteaccesses of the newsletter are put under the site that
 * holds them. A siteaccess that no site of the registry holds is a site of its own, so that nothing is left out; without a registry every
 * siteaccess is.
 *
 * @internal
 */
final class RegistrySiteGroups implements SiteGroups
{
    /** @var list<array{site: string, name: string, siteaccesses: list<string>}>|null */
    private ?array $groups = null;

    public function __construct(
        private readonly SiteAccessChoices $choices,
        private readonly ?SiteRegistry $registry = null,
    ) {
    }

    public function groups(): array
    {
        if ($this->groups !== null) {
            return $this->groups;
        }
        $offered = $this->choices->names();
        $groups = [];
        $placed = [];
        foreach ($this->registry?->list() ?? [] as $site) {
            $held = array_values(array_filter($site->siteaccessNames(), static fn (string $name): bool => in_array($name, $offered, true)));
            if ($held !== []) {
                sort($held);
                $groups[] = ['site' => $site->identifier, 'name' => $site->name, 'siteaccesses' => $held];
                array_push($placed, ...$held);
            }
        }
        foreach ($offered as $name) {
            if (!in_array($name, $placed, true)) {
                $groups[] = ['site' => $name, 'name' => $name, 'siteaccesses' => [$name]];
            }
        }
        usort($groups, static fn (array $a, array $b): int => strcasecmp($a['name'], $b['name']));

        return $this->groups = $groups;
    }

    public function siteOf(string $siteaccess): ?string
    {
        foreach ($this->groups() as $group) {
            if (in_array($siteaccess, $group['siteaccesses'], true)) {
                return $group['site'];
            }
        }

        return null;
    }

    public function siteaccessesOf(string $site): array
    {
        foreach ($this->groups() as $group) {
            if ($group['site'] === $site) {
                return $group['siteaccesses'];
            }
        }

        return [];
    }
}
