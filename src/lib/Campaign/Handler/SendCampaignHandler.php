<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Campaign\Handler;

use Masilia\IbexaNewsletter\Campaign\CampaignSender;
use Masilia\IbexaNewsletter\Campaign\Message\SendCampaign;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * @internal
 */
#[AsMessageHandler]
final readonly class SendCampaignHandler
{
    public function __construct(private CampaignSender $sender)
    {
    }

    public function __invoke(SendCampaign $message): void
    {
        $this->sender->begin($message->campaignId);
    }
}
