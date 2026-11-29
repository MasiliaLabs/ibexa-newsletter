<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Capability;

use Masilia\Contracts\IbexaAi\Os\AbstractCapability;
use Masilia\Contracts\IbexaAi\Os\CapabilityResult;
use Masilia\Contracts\IbexaAi\Os\Risk;
use Masilia\IbexaNewsletter\Admin\AdminError;
use Masilia\IbexaNewsletter\Admin\CampaignAdmin;

/**
 * @internal
 */
final class CampaignPreviewCapability extends AbstractCapability
{
    private const int TEXT_LIMIT = 3000;

    public function __construct(private readonly CampaignAdmin $campaigns)
    {
    }

    public function name(): string
    {
        return 'newsletter.campaign.preview';
    }

    public function summary(): string
    {
        return 'See the mail of a campaign (subject, sender, text) and how many people it would go to.';
    }

    public function description(): string
    {
        return 'Makes the mail of the campaign now, as it would go out, without sending it: the subject, the sender, the text version (cut if long) and the number of confirmed people of its list. Say this to the user before asking to send. A campaign that cannot be made (a missing template, a site with no sender) is reported with the reason.';
    }

    public function inputSchema(): array
    {
        return ['type' => 'object', 'properties' => ['campaign' => ['type' => 'integer', 'description' => 'The number of the campaign']], 'required' => ['campaign']];
    }

    public function risk(): Risk
    {
        return Risk::READ;
    }

    public function requires(): array
    {
        return [['masilia_newsletter', 'send']];
    }

    public function execute(array $arguments): CapabilityResult
    {
        try {
            $campaign = $this->campaigns->get(CampaignAnswers::id($arguments));
            $mail = $this->campaigns->preview((int) $campaign->getId());
            $view = $this->campaigns->view($campaign);
        } catch (AdminError $e) {
            return CampaignAnswers::refused($e);
        }

        return CapabilityResult::ok(sprintf('Campaign "%s": it would go to %s people.', $campaign->getName(), $view['recipients'] ?? 'no'), [
            'campaign' => $view['id'],
            'status' => $view['status'],
            'subject' => $mail['subject'],
            'from' => $mail['from'],
            'recipients' => $view['recipients'],
            'contents' => $view['contents'],
            'text' => mb_strlen($mail['text']) > self::TEXT_LIMIT ? mb_substr($mail['text'], 0, self::TEXT_LIMIT).'…' : $mail['text'],
        ]);
    }
}
