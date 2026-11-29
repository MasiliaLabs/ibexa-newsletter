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
            - `newsletter.lists.list()` and `newsletter.subscribers.count(list?)`: the lists and how many people are in each, by status. Numbers only.
            - `newsletter.subscribers.list(limit?, list?)`: the latest subscribers. Personal data (names and e-mail addresses), administrators only: say what was asked, no more.
            - `newsletter.campaign.draft(name, subject, list, siteaccess, content_ids?, intro?, preheader?, track?)`: writes a campaign as a draft from Ibexa contents. Nothing is sent. Find the contents first (content ids), and the list with `newsletter.lists.list`.
            - `newsletter.campaign.preview(campaign)`: the mail as it would go out and how many people it goes to. Always do this before asking to send.
            - `newsletter.campaign.test_send(campaign, addresses)`: a test to 1 to 5 addresses (the person's own), marked as a test.
            - `newsletter.campaign.send(campaign, recipients)`: sends it for real to every confirmed person of the list, and **cannot be undone**. Give `recipients` as the preview said; it is refused if the list changed. Never send without the person's explicit go-ahead for that campaign and that number of people.
            - `newsletter.campaign.report(campaign?)`: the campaigns, or the numbers of one (sent, failed, bounced, complaints, who left, and openings and clicks when it was measured).

            ## How to write a campaign
            Draft, then preview, then a test to the person, then send only when they say so. Keep the introduction short, plain text. Do not invent contents: use the ones the person names or that you found.
            PROMPT;
    }
}
