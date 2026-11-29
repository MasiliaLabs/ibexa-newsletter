<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Campaign;

/**
 * A campaign made into a mail for one person (or for a preview): what is written, from whom, and the link that leaves the list.
 *
 * @internal
 */
final readonly class RenderedCampaign
{
    public function __construct(
        public string $subject,
        public string $html,
        public string $text,
        public string $fromAddress,
        public string $unsubscribeUrl,
    ) {
    }
}
