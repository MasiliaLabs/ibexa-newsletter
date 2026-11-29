<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Skill;

use Masilia\Contracts\IbexaAi\Os\Skill;

/**
 * What the newsletter lets the assistant do, told to it. It grows with the capabilities of the package.
 *
 * @internal
 */
final readonly class NewsletterSkill implements Skill
{
    public function name(): string
    {
        return 'The newsletter';
    }

    public function instructions(): string
    {
        return <<<'PROMPT'
            The site has a newsletter: people subscribe, confirm by e-mail, and can unsubscribe.

            ## Capabilities
            - `newsletter.subscribers.list(limit?, list?)`: how many people subscribed, and the latest ones. Personal data (names and e-mail addresses), administrators only: say what was asked, no more.
            PROMPT;
    }
}
