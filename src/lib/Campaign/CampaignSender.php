<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Campaign;

use DateTimeImmutable;
use InvalidArgumentException;
use Masilia\IbexaNewsletter\Campaign\Message\SendBatch;
use Masilia\IbexaNewsletter\Campaign\Message\SendCampaign;
use Masilia\IbexaNewsletter\Persistence\CampaignStore;
use Masilia\IbexaNewsletter\Persistence\DeliveryStore;
use Masilia\IbexaNewsletter\Persistence\Entity\Campaign;
use Masilia\IbexaNewsletter\Persistence\Entity\Delivery;
use Masilia\IbexaNewsletter\Persistence\SubscriberDirectory;
use Masilia\IbexaNewsletter\Subscription\SubscriberStatus;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\DelayStamp;
use Symfony\Component\Messenger\Stamp\DispatchAfterCurrentBusStamp;
use Symfony\Component\Messenger\Stamp\HandledStamp;
use Throwable;

/**
 * A campaign going out. It is started (`queue`), which marks it as going out and queues a message; the message lists the people it goes
 * to (a line each, never twice for one person); batches of mails follow, one message each, paced; the last one closes the campaign.
 * Each mail is claimed before it is written, so that a batch handled twice, or by two workers, writes it once. What failed is in the
 * report, and can be tried again (`retry`); a campaign can be stopped at any time (`cancel`).
 *
 * @internal
 */
final readonly class CampaignSender
{
    public const int MAX_TEST_ADDRESSES = 5;

    public function __construct(
        private CampaignStore $campaigns,
        private DeliveryStore $deliveries,
        private SubscriberDirectory $directory,
        private CampaignRenderer $renderer,
        private MailerInterface $mailer,
        private MessageBusInterface $bus,
        private SendingSettings $settings,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * How many people the campaign would go to now: the confirmed ones of its list.
     */
    public function recipients(Campaign $campaign): int
    {
        return $this->directory->counts()[$campaign->getListId()]['confirmed'] ?? 0;
    }

    /**
     * Sends the campaign: it is marked as going out (so it cannot be changed or started twice) and the message that lists its people
     * is queued. Without a transport routed for the messages they are handled at once, in this process, and that is said in the log.
     */
    public function queue(Campaign $campaign): void
    {
        $this->markAsGoingOut($campaign);
        $this->dispatch(new SendCampaign((int) $campaign->getId()), 'SendCampaign');
    }

    /** Marks the campaign as going out (so it cannot be changed or started twice); a campaign that is already going out stays so. */
    public function markAsGoingOut(Campaign $campaign): void
    {
        if ($campaign->getStatus() !== CampaignStatus::Sending) {
            $campaign->start();
            $this->campaigns->save();
        }
    }

    /** What the message `SendCampaign` does: the lines of the campaign are made, and the first batch is queued (unless the caller writes them itself). */
    public function begin(int $campaignId, bool $queueFirstBatch = true): void
    {
        $campaign = $this->campaigns->find($campaignId);
        if (!$campaign instanceof Campaign || $campaign->getStatus() !== CampaignStatus::Sending) {
            return;
        }
        $made = $this->deliveries->prepare($campaignId, $campaign->getListId());
        $this->logger->info('Campaign {id} starts: {made} people added to it.', ['id' => $campaignId, 'made' => $made]);
        if ($queueFirstBatch) {
            $this->dispatch(new SendBatch($campaignId), 'SendBatch');
        }
    }

    /**
     * What the message `SendBatch` does: writes to the next people, and says whether there is more. The campaign is closed when nobody
     * waits any more.
     */
    public function processBatch(int $campaignId, int $afterId = 0): BatchOutcome
    {
        $campaign = $this->campaigns->find($campaignId);
        if (!$campaign instanceof Campaign || $campaign->getStatus() !== CampaignStatus::Sending) {
            return new BatchOutcome();
        }
        $lines = $this->deliveries->pending($campaignId, $this->settings->batchSize, $afterId);
        if ($lines === []) {
            $campaign->finish();
            $this->campaigns->save();
            $this->logger->info('Campaign {id} is over.', ['id' => $campaignId]);

            return new BatchOutcome();
        }

        $reason = $this->unusable($campaign);
        $sent = $failed = $skipped = 0;
        foreach ($lines as $line) {
            $result = $reason === null ? $this->write($campaign, $line) : $this->fail($line, $reason);
            match ($result) {
                DeliveryStatus::Sent => ++$sent,
                DeliveryStatus::Failed => ++$failed,
                default => ++$skipped,
            };
        }
        $last = (int) end($lines)->getId();

        return new BatchOutcome($sent, $failed, $skipped, true, $last);
    }

    /** What the message `SendBatch` queues next, once the batch is done. */
    public function next(int $campaignId, BatchOutcome $outcome): void
    {
        if ($outcome->more) {
            $this->dispatch(new SendBatch($campaignId, $outcome->lastId), 'SendBatch', $this->settings->delayMilliseconds($outcome->sent + $outcome->failed));
        }
    }

    /** Stops the campaign: what was sent was sent, the people who waited are skipped. */
    public function cancel(Campaign $campaign): int
    {
        $campaign->cancel();
        $this->campaigns->save();
        $skipped = $this->deliveries->skipPending((int) $campaign->getId(), 'The campaign was cancelled.');
        $this->logger->info('Campaign {id} cancelled: {skipped} mails will not go out.', ['id' => $campaign->getId(), 'skipped' => $skipped]);

        return $skipped;
    }

    /**
     * Tries again what failed (and what a dead worker left half done): the campaign goes out again for those people only.
     *
     * @return int How many people wait again
     */
    public function retry(Campaign $campaign): int
    {
        if (!in_array($campaign->getStatus(), [CampaignStatus::Sent, CampaignStatus::Sending], true)) {
            throw InvalidCampaignChange::from($campaign->getStatus(), 'tried again');
        }
        $again = $this->deliveries->retry((int) $campaign->getId(), $this->settings->maxAttempts);
        if ($again > 0) {
            if ($campaign->getStatus() === CampaignStatus::Sent) {
                $campaign->reopen();
                $this->campaigns->save();
            }
            $this->dispatch(new SendBatch((int) $campaign->getId()), 'SendBatch');
        }

        return $again;
    }

    /**
     * The campaign as a test: a mail to some addresses, marked as a test, with no personal link. Nothing is recorded.
     *
     * @param list<string> $addresses
     *
     * @return int How many mails were written
     */
    public function sendTest(Campaign $campaign, array $addresses): int
    {
        $addresses = array_values(array_unique(array_map(static fn (string $a): string => strtolower(trim($a)), $addresses)));
        if ($addresses === [] || count($addresses) > self::MAX_TEST_ADDRESSES) {
            throw new InvalidArgumentException(sprintf('Give 1 to %d addresses.', self::MAX_TEST_ADDRESSES));
        }
        foreach ($addresses as $address) {
            if (filter_var($address, FILTER_VALIDATE_EMAIL) === false) {
                throw new InvalidArgumentException(sprintf('"%s" is not an email address.', $address));
            }
        }
        $rendered = $this->renderer->render($campaign);
        foreach ($addresses as $address) {
            $this->mailer->send(CampaignMail::build($rendered, $address, true));
        }

        return count($addresses);
    }

    /** Why no mail of the campaign can be made (the same for everyone), or null. */
    private function unusable(Campaign $campaign): ?string
    {
        try {
            $this->renderer->render($campaign);

            return null;
        } catch (Throwable $e) {
            $this->logger->error('Campaign {id} cannot be made: {message}', ['id' => $campaign->getId(), 'message' => $e->getMessage()]);

            return $e->getMessage();
        }
    }

    private function fail(Delivery $line, string $reason): DeliveryStatus
    {
        $line->markFailed($reason);
        $this->deliveries->save();

        return DeliveryStatus::Failed;
    }

    private function write(Campaign $campaign, Delivery $line): DeliveryStatus
    {
        if (!$this->deliveries->claim($line)) {
            return DeliveryStatus::Skipped; // another worker has it
        }
        $subscriber = $this->directory->find($line->getSubscriberId());
        if ($subscriber === null || $subscriber->getStatus() !== SubscriberStatus::Confirmed) {
            $line->markSkipped($subscriber === null ? 'The person was erased.' : 'The person is no longer subscribed.');
            $this->deliveries->save();

            return DeliveryStatus::Skipped;
        }
        try {
            $this->mailer->send(CampaignMail::build($this->renderer->render($campaign, $subscriber), $subscriber->getEmail()));
            $line->markSent(new DateTimeImmutable());
            $this->deliveries->save();

            return DeliveryStatus::Sent;
        } catch (Throwable $e) {
            $this->logger->warning('A mail of campaign {id} failed: {message}', ['id' => $campaign->getId(), 'message' => $e->getMessage()]);

            return $this->fail($line, $e->getMessage());
        }
    }

    private function dispatch(object $message, string $name, int $delayMilliseconds = 0): void
    {
        $stamps = [new DispatchAfterCurrentBusStamp()];
        if ($delayMilliseconds > 0) {
            $stamps[] = new DelayStamp($delayMilliseconds);
        }
        $envelope = $this->bus->dispatch($message, $stamps);
        if ($envelope->last(HandledStamp::class) !== null) {
            $this->logger->warning('{message} was handled at once, in this process: route the messages of masilia/ibexa-newsletter to a Messenger transport to send in the background.', ['message' => $name]);
        }
    }
}
