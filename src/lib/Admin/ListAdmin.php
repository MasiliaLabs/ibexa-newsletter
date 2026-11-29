<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Admin;

use Masilia\IbexaNewsletter\Campaign\SiteLists;
use Masilia\IbexaNewsletter\Persistence\Entity\NewsletterList;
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
