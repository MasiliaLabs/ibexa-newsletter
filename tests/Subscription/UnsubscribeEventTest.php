<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Tests\Subscription;

use Masilia\IbexaNewsletter\Persistence\DoctrineEventStore;
use Masilia\IbexaNewsletter\Persistence\DoctrineSubscriberStore;
use Masilia\IbexaNewsletter\Persistence\Entity\Subscriber;
use Masilia\IbexaNewsletter\Subscription\SubscriptionMailer;
use Masilia\IbexaNewsletter\Subscription\Subscriptions;
use Masilia\IbexaNewsletter\Tests\Support\CountingMailer;
use Masilia\IbexaNewsletter\Tests\Support\TestDatabase;
use Masilia\IbexaNewsletter\Tests\Support\TestSettings;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

final class UnsubscribeEventTest extends TestCase
{
    public function testLeavingFromACampaignMailIsCountedForThatCampaign(): void
    {
        $em = TestDatabase::entityManager();
        $store = new DoctrineSubscriberStore($em);
        $events = new DoctrineEventStore($em);
        $provider = TestSettings::fromParameters(['masilia_ibexa_newsletter:from_address' => 'a@example.org', 'masilia_ibexa_newsletter:list_id' => 'fr']);
        $subscriptions = new Subscriptions($store, new SubscriptionMailer(new CountingMailer(), new Environment(new ArrayLoader([])), $provider), $this->createStub(UrlGeneratorInterface::class), $provider, new NullLogger(), null, null, $events);
        $ada = (new Subscriber())->setEmail('ada@example.org')->setListId('fr')->setConfirmed(true);
        $ada->generateConfirmationToken();
        $store->add($ada);
        $bob = (new Subscriber())->setEmail('bob@example.org')->setListId('fr')->setConfirmed(true);
        $bob->generateConfirmationToken();
        $store->add($bob);

        self::assertTrue($subscriptions->unsubscribe((string) $ada->getConfirmationToken(), 7)->success);
        self::assertTrue($subscriptions->unsubscribe((string) $bob->getConfirmationToken())->success, 'a link of an older mail has no campaign');

        self::assertSame(1, $events->counts(7)['unsubscribe']['total']);
        self::assertSame(1, $events->counts(7)['unsubscribe']['unique']);
    }
}
