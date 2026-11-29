<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Persistence;

use Masilia\IbexaNewsletter\Persistence\Entity\NewsletterList;

/**
 * Where the lists are kept.
 *
 * @internal
 */
interface ListStore
{
    /** @return list<NewsletterList> By name */
    public function all(): array;

    public function byIdentifier(string $identifier): ?NewsletterList;

    /** The list of this identifier: made, named like it, when it does not exist yet. */
    public function ensure(string $identifier, string $name): NewsletterList;

    public function add(NewsletterList $list): void;

    public function remove(NewsletterList $list): void;

    /** Keeps the changes made to lists that were read from the store. */
    public function save(): void;
}
