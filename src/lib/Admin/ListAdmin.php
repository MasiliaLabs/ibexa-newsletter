<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Admin;

use Masilia\IbexaNewsletter\Campaign\SiteAccessChoices;
use Masilia\IbexaNewsletter\Campaign\SiteGroups;
use Masilia\IbexaNewsletter\Campaign\SiteLists;
use Masilia\IbexaNewsletter\Persistence\Entity\NewsletterList;
use Masilia\IbexaNewsletter\Persistence\ListSiteStore;
use Masilia\IbexaNewsletter\Persistence\ListStore;
use Masilia\IbexaNewsletter\Persistence\SubscriberDirectory;
use Masilia\IbexaNewsletter\Security\NewsletterAccess;

/**
 * The lists, as the admin changes them. The identifier of a list is the `list_id` that the sites give: it is made once, and never
 * changed (the subscribers and the proofs name it); a list that has subscribers is not deleted.
 *
 * @internal
 */
final readonly class ListAdmin
{
    private const string IDENTIFIER = '/^[a-z0-9][a-z0-9_-]{0,63}$/';

    public function __construct(
        private ListStore $lists,
        private SubscriberDirectory $directory,
        private SiteLists $sites,
        private NewsletterAccess $access,
        private ListSiteStore $links,
        private SiteAccessChoices $choices,
        private SiteGroups $groups,
    ) {
    }

    /**
     * @return list<array{identifier: string, name: string, description: ?string, siteaccesses: list<string>, counts: array{total: int, pending: int, confirmed: int, unsubscribed: int, rejected: int}}>
     */
    public function all(): array
    {
        $counts = $this->directory->counts();
        $rows = [];
        $seen = [];
        foreach ($this->lists->all() as $list) {
            $seen[$list->getIdentifier()] = true;
            $rows[] = self::row($list->getIdentifier(), $list->getName(), $list->getDescription(), $counts[$list->getIdentifier()] ?? null, $this->sites->sitesOf($list->getIdentifier()));
        }
        // A list that subscribers name and that has no row (made by something else than the form): shown, so that nobody is hidden.
        foreach ($counts as $identifier => $count) {
            if (!isset($seen[$identifier])) {
                $rows[] = self::row($identifier, $identifier, null, $count, $this->sites->sitesOf($identifier));
            }
        }

        $allowed = $this->access->allowedLists('view_subscribers');

        return $allowed === null ? $rows : array_values(array_filter($rows, static fn (array $row): bool => in_array($row['identifier'], $allowed, true)));
    }

    /**
     * The lists the siteaccesses of a site have (the filter "Site" of the pages).
     *
     * @return list<string>
     */
    public function listsOfSite(string $site): array
    {
        $lists = [];
        foreach ($this->groups->siteaccessesOf($site) as $siteaccess) {
            $list = $this->sites->listOf($siteaccess);
            if ($list !== null) {
                $lists[$list] = $list;
            }
        }

        return array_values($lists);
    }

    /**
     * The sites a list can be given to, with the siteaccesses (languages) under each: those that the role covers.
     *
     * @return list<array{site: string, name: string, siteaccesses: list<string>}>
     */
    public function catalog(): array
    {
        $catalog = [];
        foreach ($this->groups->groups() as $group) {
            $covered = array_values(array_filter($group['siteaccesses'], fn (string $name): bool => $this->access->canSiteAccess($name, 'view_subscribers')));
            if ($covered !== []) {
                $catalog[] = ['site' => $group['site'], 'name' => $group['name'], 'siteaccesses' => $covered];
            }
        }

        return $catalog;
    }

    /**
     * The siteaccesses a list belongs to are exactly these: each leaves the list it had (and falls back to its `list_id` setting when it
     * has no list any more). The role has to cover every siteaccess that changes (those taken and those let go) and the list.
     *
     * @param list<string> $siteaccesses
     *
     * @return list<string> The siteaccesses of the list now
     */
    public function linkSites(string $identifier, array $siteaccesses): array
    {
        $this->lists->byIdentifier($identifier) ?? throw AdminError::notFound(sprintf('There is no list "%s".', $identifier));
        $this->guard($identifier);
        $siteaccesses = array_values(array_unique($siteaccesses));
        $unknown = array_values(array_diff($siteaccesses, $this->choices->names()));
        if ($unknown !== []) {
            throw AdminError::invalid('Some of these are not sites.', array_map(static fn (string $name): array => ['path' => 'siteaccesses', 'message' => sprintf('"%s" is not a site.', $name)], $unknown));
        }
        // A site always has a list: one that is let go of falls back to the list its settings name. If that is this very list, letting it go
        // changes nothing; it is told, not pretended (the site has to be given to another list).
        $stuck = array_values(array_filter(array_diff($this->sites->sitesOf($identifier), $siteaccesses), fn (string $name): bool => $this->sites->fallbackOf($name) === $identifier));
        if ($stuck !== []) {
            throw AdminError::invalid('A site always has a list.', array_map(static fn (string $name): array => ['path' => 'siteaccesses', 'message' => sprintf('"%s" cannot leave "%s": its settings name this list, so it would come back. Give it to another list instead.', $name, $identifier)], $stuck));
        }
        $changing = array_values(array_unique([...$siteaccesses, ...array_keys(array_filter($this->links->all(), static fn (string $list): bool => $list === $identifier))]));
        foreach ($changing as $name) {
            if (!$this->access->canSiteAccess($name, 'manage_subscribers')) {
                throw AdminError::forbidden(sprintf('Your role does not cover the site "%s" for this.', $name));
            }
        }
        $this->links->replace($identifier, $siteaccesses);

        return $siteaccesses;
    }

    public function create(string $identifier, string $name, ?string $description): NewsletterList
    {
        // A list is what the sites name as their `list_id`: making one is for a role that is not limited to some sites.
        if (!$this->access->unrestricted('manage_subscribers')) {
            throw AdminError::forbidden('A role limited to some sites cannot make lists: they come with the sites.');
        }
        $identifier = trim($identifier);
        $name = trim($name);
        $problems = [];
        if (preg_match(self::IDENTIFIER, $identifier) !== 1) {
            $problems[] = ['path' => 'identifier', 'message' => 'Letters in lower case, digits, "-" and "_" (64 at most), starting with a letter or a digit.'];
        }
        if ($name === '' || mb_strlen($name) > 255) {
            $problems[] = ['path' => 'name', 'message' => 'A name of 1 to 255 characters.'];
        }
        if ($problems !== []) {
            throw AdminError::invalid('The list is not valid.', $problems);
        }
        if ($this->lists->byIdentifier($identifier) !== null) {
            throw AdminError::conflict(sprintf('There is a list "%s" already.', $identifier));
        }

        $list = new NewsletterList($identifier, $name, $this->description($description));
        $this->lists->add($list);

        return $list;
    }

    public function update(string $identifier, string $name, ?string $description): NewsletterList
    {
        $list = $this->lists->byIdentifier($identifier) ?? throw AdminError::notFound(sprintf('There is no list "%s".', $identifier));
        $this->guard($identifier);
        $name = trim($name);
        if ($name === '' || mb_strlen($name) > 255) {
            throw AdminError::invalid('The list is not valid.', [['path' => 'name', 'message' => 'A name of 1 to 255 characters.']]);
        }
        $list->setName($name)->setDescription($this->description($description));
        $this->lists->save();

        return $list;
    }

    public function delete(string $identifier): void
    {
        $list = $this->lists->byIdentifier($identifier) ?? throw AdminError::notFound(sprintf('There is no list "%s".', $identifier));
        $this->guard($identifier);
        $total = $this->directory->counts()[$identifier]['total'] ?? 0;
        if ($total > 0) {
            throw AdminError::conflict(sprintf('The list "%s" has %d subscriber(s): move or erase them first.', $identifier, $total));
        }
        $this->links->forget($identifier);
        $this->lists->remove($list);
    }

    private function guard(string $identifier): void
    {
        if (!$this->access->canList($identifier, 'manage_subscribers')) {
            throw AdminError::forbidden(sprintf('Your role does not cover the list "%s" for this.', $identifier));
        }
    }

    private function description(?string $description): ?string
    {
        $description = $description === null ? null : trim($description);

        return $description === '' ? null : $description;
    }

    /**
     * @param array{total: int, pending: int, confirmed: int, unsubscribed: int, rejected: int}|null $counts
     * @param list<string>                                                                           $sites  The siteaccesses whose list it is
     *
     * @return array{identifier: string, name: string, description: ?string, siteaccesses: list<string>, counts: array{total: int, pending: int, confirmed: int, unsubscribed: int, rejected: int}}
     */
    private static function row(string $identifier, string $name, ?string $description, ?array $counts, array $sites): array
    {
        return [
            'identifier' => $identifier,
            'name' => $name,
            'description' => $description,
            'siteaccesses' => $sites,
            'counts' => $counts ?? ['total' => 0, 'pending' => 0, 'confirmed' => 0, 'unsubscribed' => 0, 'rejected' => 0],
        ];
    }
}
