<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Tests\Persistence;

use DateTimeImmutable;
use Masilia\IbexaNewsletter\Persistence\Entity\Subscriber;
use Masilia\IbexaNewsletter\Subscription\SubscriberStatus;
use PHPUnit\Framework\TestCase;

final class SubscriberStatusTest extends TestCase
{
    private function subscriber(): Subscriber
    {
        return (new Subscriber())->setEmail('a@example.org');
    }

    public function testSomeoneWhoHasNotConfirmedIsPending(): void
    {
        self::assertSame(SubscriberStatus::Pending, $this->subscriber()->getStatus());
    }

    public function testSomeoneWhoConfirmedIsConfirmedAndReceivesCampaigns(): void
    {
        $status = $this->subscriber()->setConfirmed(true)->getStatus();

        self::assertSame(SubscriberStatus::Confirmed, $status);
        self::assertTrue($status->receivesCampaigns());
    }

    public function testSomeoneWhoLeftIsUnsubscribedWithTheDateAndNoLink(): void
    {
        $at = new DateTimeImmutable('2026-11-30 10:00:00');
        $subscriber = $this->subscriber()->setConfirmed(true)->unsubscribe($at);
        $subscriber->setConfirmationToken('t');
        $subscriber->unsubscribe($at);

        self::assertSame(SubscriberStatus::Unsubscribed, $subscriber->getStatus());
        self::assertSame($at, $subscriber->getUnsubscribedAt());
        self::assertNull($subscriber->getConfirmationToken());
        self::assertFalse($subscriber->getStatus()->receivesCampaigns());
    }

    public function testResubscribingForgetsThatTheyLeft(): void
    {
        $subscriber = $this->subscriber()->setConfirmed(true)->unsubscribe();
        $subscriber->resubscribe();

        self::assertSame(SubscriberStatus::Confirmed, $subscriber->getStatus());
        self::assertNull($subscriber->getUnsubscribedAt());
    }

    public function testARejectedAddressIsRejectedWhateverElseIsTrue(): void
    {
        $subscriber = $this->subscriber()->setConfirmed(true);
        $subscriber->reject();

        self::assertSame(SubscriberStatus::Rejected, $subscriber->getStatus());
        self::assertNotNull($subscriber->getRejectedAt());
        self::assertFalse($subscriber->getStatus()->receivesCampaigns());
    }

    public function testAnUnconfirmedPersonWhoLeftHasLeft(): void
    {
        self::assertSame(SubscriberStatus::Unsubscribed, $this->subscriber()->unsubscribe()->getStatus());
    }

    public function testTheSourceIsTheFormUntilSomethingElseSaysIt(): void
    {
        $subscriber = $this->subscriber();
        self::assertSame('form', $subscriber->getSource());

        self::assertSame('import', $subscriber->setSource('import')->getSource());
    }
}
