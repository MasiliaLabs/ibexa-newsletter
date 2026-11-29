<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Capability;

use Masilia\Contracts\IbexaAi\Os\AbstractCapability;
use Masilia\Contracts\IbexaAi\Os\CapabilityResult;
use Masilia\Contracts\IbexaAi\Os\Preview;
use Masilia\Contracts\IbexaAi\Os\Risk;
use Masilia\IbexaNewsletter\Admin\AdminError;
use Masilia\IbexaNewsletter\Admin\CampaignAdmin;
use Throwable;

/**
 * Writes to people, and it cannot be undone: the highest tier that writes, with the number of people on the card of approval.
 *
 * @internal
 */
final class CampaignSendCapability extends AbstractCapability
{
    public function __construct(private readonly CampaignAdmin $campaigns)
    {
    }

    public function name(): string
    {
        return 'newsletter.campaign.send';
    }

    public function summary(): string
    {
        return 'Send a campaign to its list, for real. It cannot be undone.';
    }

    public function description(): string
    {
        return 'Sends the campaign to every confirmed person of its list. It cannot be undone, so the user must have seen the preview (newsletter.campaign.preview) and ideally a test. Give `recipients`: the number of people the preview said. If the list has changed since, it is refused, so that nobody is sent to by surprise. It goes out in the background, at the pace of the settings.';
    }

    public function inputSchema(): array
    {
        return ['type' => 'object', 'properties' => ['campaign' => ['type' => 'integer', 'description' => 'The number of the campaign'], 'recipients' => ['type' => 'integer', 'description' => 'How many people it goes to, as newsletter.campaign.preview said']], 'required' => ['campaign', 'recipients']];
    }

    public function risk(): Risk
    {
        return Risk::DESTRUCTIVE;
    }

    public function requires(): array
    {
        return [['masilia_newsletter', 'send']];
    }

    public function validate(array $arguments): ?string
    {
        try {
            $campaign = $this->campaigns->get(CampaignAnswers::id($arguments));
        } catch (AdminError $e) {
            return $e->getMessage();
        }
        if (!$campaign->getStatus()->isEditable()) {
            return sprintf('A campaign that is %s cannot be sent.', $campaign->getStatus()->value);
        }
        $now = (int) ($this->campaigns->view($campaign)['recipients'] ?? 0);
        $said = is_int($arguments['recipients'] ?? null) ? $arguments['recipients'] : -1;
        if ($now === 0) {
            return 'Nobody has confirmed their subscription to this list: there is nobody to send to.';
        }

        return $now === $said ? null : sprintf('The list has %d people now, not %d: check with newsletter.campaign.preview and ask again.', $now, $said);
    }

    public function preview(array $arguments): Preview
    {
        try {
            $campaign = $this->campaigns->get(CampaignAnswers::id($arguments));
            $people = (string) ($this->campaigns->view($campaign)['recipients'] ?? '?');

            return new Preview('Send a newsletter campaign to its list', [['Campaign', $campaign->getName()], ['Subject', $campaign->getSubject()], ['List', $campaign->getListId()], ['Goes to', $people.' people']], ['It cannot be undone: '.$people.' people will get this mail.']);
        } catch (Throwable) {
            return new Preview('Send a newsletter campaign to its list', [['Campaign', (string) CampaignAnswers::id($arguments)]], ['It cannot be undone.']);
        }
    }

    public function execute(array $arguments): CapabilityResult
    {
        try {
            $campaign = $this->campaigns->get(CampaignAnswers::id($arguments));
            // The approval of the person is the confirmation: for a big list the name that a person would type in the admin is given here.
            $sent = $this->campaigns->send((int) $campaign->getId(), is_int($arguments['recipients'] ?? null) ? $arguments['recipients'] : -1, $campaign->getName());
        } catch (AdminError $e) {
            return CampaignAnswers::refused($e);
        }

        return CapabilityResult::ok(sprintf('Campaign "%s" is going out to %d people.', $sent->getName(), (int) $arguments['recipients']), ['campaign' => $sent->getId(), 'status' => $sent->getStatus()->value]);
    }
}
