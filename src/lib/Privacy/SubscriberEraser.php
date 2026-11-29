<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Privacy;

use Masilia\IbexaNewsletter\Persistence\ConsentStore;
use Masilia\IbexaNewsletter\Persistence\DeliveryStore;
use Masilia\IbexaNewsletter\Persistence\Entity\Subscriber;
use Masilia\IbexaNewsletter\Persistence\ErasureStore;
use Masilia\IbexaNewsletter\Persistence\EventStore;
use Masilia\IbexaNewsletter\Persistence\SubscriberDirectory;

/**
 * The right to erasure: the subscriber, the proofs of their consent and their lines in the campaigns are deleted, and a trace that holds nothing about the person (the
 * list, the date, the way) says that it was done. The subscriber goes last: if something fails halfway, the person is still there to be
 * erased again, and nothing of theirs is left without a subscriber to find it by.
 *
 * @internal
 */
final readonly class SubscriberEraser
{
    public const string SOURCE_ADMIN = 'admin';
    public const string SOURCE_CLI = 'cli';
    public const string SOURCE_PURGE = 'purge';

    public function __construct(
        private SubscriberDirectory $directory,
        private ConsentStore $consents,
        private ErasureStore $erasures,
        private ?DeliveryStore $deliveries = null,
        private ?EventStore $events = null,
    ) {
    }

    public function erase(Subscriber $subscriber, string $source): void
    {
        $id = $subscriber->getId();
        $list = $subscriber->getListId();
        if ($id !== null) {
            $this->consents->eraseFor($id);
            $this->deliveries?->eraseForSubscriber($id);
            $this->events?->eraseForSubscriber($id);
        }
        $this->erasures->record($list, $source);
        $this->directory->remove($subscriber);
    }
}
