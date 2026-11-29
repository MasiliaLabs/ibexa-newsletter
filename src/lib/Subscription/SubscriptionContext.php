<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Subscription;

/**
 * Where a subscription request comes from: the address of the visitor (made too coarse before it is kept) and the way they came.
 *
 * @internal
 */
final readonly class SubscriptionContext
{
    /** @param string $source `form` (a subscribe form), `import` or `admin` */
    public function __construct(
        public ?string $ip = null,
        public string $source = 'form',
    ) {
    }
}
