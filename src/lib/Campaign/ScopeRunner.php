<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Campaign;

/**
 * Runs something as if a given siteaccess were the one being served: its settings, its design, its languages. A campaign is made in a
 * worker or a command, where no siteaccess was matched, and the site it speaks for is the campaign's to say.
 *
 * @internal
 */
interface ScopeRunner
{
    /**
     * @template T
     *
     * @param callable(): T $callback
     *
     * @return T
     */
    public function run(string $siteaccess, callable $callback): mixed;
}
