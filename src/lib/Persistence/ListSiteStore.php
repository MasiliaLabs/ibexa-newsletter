<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Persistence;

/**
 * Where the links between the siteaccesses and their lists are kept.
 *
 * @internal
 */
interface ListSiteStore
{
    /** @return array<string, string> The list of each linked siteaccess */
    public function all(): array;

    public function listOf(string $siteaccess): ?string;

    /**
     * The siteaccesses of a list are exactly these: each is taken from the list it had, and the ones the list had are let go.
     *
     * @param list<string> $siteaccesses
     */
    public function replace(string $list, array $siteaccesses): void;

    /** The siteaccesses of a list are no longer linked (the list is deleted). */
    public function forget(string $list): void;
}
