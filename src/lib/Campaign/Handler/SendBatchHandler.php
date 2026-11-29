<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Campaign\Handler;

use Masilia\IbexaNewsletter\Campaign\CampaignSender;
use Masilia\IbexaNewsletter\Campaign\Message\SendBatch;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * @internal
 */
#[AsMessageHandler]
final readonly class SendBatchHandler
{
    public function __construct(private CampaignSender $sender)
    {
    }

    public function __invoke(SendBatch $message): void
    {
        $this->sender->next($message->campaignId, $this->sender->processBatch($message->campaignId, $message->afterId));
    }
}
