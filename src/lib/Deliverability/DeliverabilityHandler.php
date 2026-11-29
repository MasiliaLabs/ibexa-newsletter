<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Deliverability;

use DateTimeImmutable;
use Masilia\IbexaNewsletter\Persistence\DeliveryStore;
use Masilia\IbexaNewsletter\Persistence\EventStore;
use Masilia\IbexaNewsletter\Persistence\SubscriberDirectory;
use Masilia\IbexaNewsletter\Persistence\SubscriberStore;
use Masilia\IbexaNewsletter\Subscription\SubscriberStatus;
use Masilia\IbexaNewsletter\Tracking\EventType;
use Psr\Log\LoggerInterface;

/**
 * What a provider's word does to the people: an address that bounced for good, or complained, is refused from then on (it is never
 * written to again, and the visitor who tries it is not told); one that bounced for now is counted, and refused when it has done so too
 * many times lately. Every event is kept for the dashboard, with the campaign whose mail it was about.
 *
 * @internal
 */
final readonly class DeliverabilityHandler
{
    public function __construct(
        private SubscriberDirectory $directory,
        private SubscriberStore $subscribers,
        private DeliveryStore $deliveries,
        private EventStore $events,
        private DeliverabilitySettings $settings,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @param list<ProviderEvent> $events
     *
     * @return int How many people were refused
     */
    public function apply(array $events, ?DateTimeImmutable $now = null): int
    {
        $now ??= new DateTimeImmutable();
        $refused = 0;
        foreach ($events as $event) {
            foreach ($this->directory->byEmail($event->email) as $subscriber) {
                $id = (int) $subscriber->getId();
                $this->events->record($event->type, $this->deliveries->latestCampaignFor($id), $id, null, $event->at ?? $now);
                $refuse = match ($event->type) {
                    EventType::HardBounce, EventType::Complaint => true,
                    EventType::SoftBounce => $this->events->softBounces($id, $now->modify(sprintf('-%d days', $this->settings->softBounceDays))) >= $this->settings->softBounceLimit,
                    default => false,
                };
                if ($refuse && $subscriber->getStatus() !== SubscriberStatus::Rejected) {
                    $subscriber->reject($now);
                    $this->subscribers->save();
                    $this->deliveries->skipPendingFor($id, 'The address was refused: '.$event->type->value.'.');
                    ++$refused;
                    $this->logger->info('A subscriber of list {list} is refused: {type}.', ['list' => $subscriber->getListId(), 'type' => $event->type->value]);
                }
            }
        }

        return $refused;
    }
}
