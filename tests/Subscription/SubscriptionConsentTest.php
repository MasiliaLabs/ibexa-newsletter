<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Tests\Subscription;

use Masilia\IbexaNewsletter\Subscription\SubscriberStatus;
use Masilia\IbexaNewsletter\Subscription\SubscriptionContext;
use Masilia\IbexaNewsletter\Subscription\SubscriptionMailer;
use Masilia\IbexaNewsletter\Subscription\Subscriptions;
use Masilia\IbexaNewsletter\Tests\Support\InMemoryStores;
use Masilia\IbexaNewsletter\Tests\Support\TestSettings;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\RawMessage;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\RequestContext;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

/** What is kept when somebody subscribes: the list, the proof of their consent, where they came from, and how they leave. */
final class SubscriptionConsentTest extends TestCase
{
    private InMemoryStores $stores;

    /** @var list<RawMessage> */
    private array $sent = [];

    private function subscriptions(): Subscriptions
    {
        $this->stores = new InMemoryStores();
        $sent = &$this->sent;
        $mailer = new class($sent) implements MailerInterface {
            /** @param list<RawMessage> $sent */
            public function __construct(private array &$sent)
            {
            }

            public function send(RawMessage $message, ?Envelope $envelope = null): void
            {
                $this->sent[] = $message;
            }
        };
        $urls = new class implements UrlGeneratorInterface {
            public function generate(string $name, array $parameters = [], int $referenceType = self::ABSOLUTE_PATH): string
            {
                return 'https://site.test/'.$name.'/'.($parameters['token'] ?? '');
            }

            public function setContext(RequestContext $context): void
            {
            }

            public function getContext(): RequestContext
            {
                return new RequestContext();
            }
        };
        $twig = new Environment(new ArrayLoader(['@ibexadesign/emails/subscription_confirmation.html.twig' => '{{ confirmUrl }}']));
        $settings = TestSettings::fromParameters([
            'masilia_ibexa_newsletter:from_address' => 'news@example.org',
            'masilia_ibexa_newsletter:list_id' => 'fr',
            'masilia_ibexa_newsletter:list_name' => 'la lettre',
            'masilia_ibexa_newsletter:consent_text' => 'I agree to receive the newsletter',
            'masilia_ibexa_newsletter:consent_version' => '3',
        ]);

        return new Subscriptions($this->stores, new SubscriptionMailer($mailer, $twig, $settings), $urls, $settings, new NullLogger(), $this->stores, $this->stores);
    }

    public function testASubscriptionKeepsTheProofOfTheConsentTheListAndWhereThePersonCameFrom(): void
    {
        $subscriptions = $this->subscriptions();

        $result = $subscriptions->subscribe(['email' => 'ada@example.org', 'name' => 'Ada'], new SubscriptionContext('203.0.113.77', 'form'));

        self::assertTrue($result->success);
        $subscriber = $this->stores->byEmail('ada@example.org', 'fr');
        self::assertNotNull($subscriber);
        self::assertSame('form', $subscriber->getSource());
        self::assertSame(SubscriberStatus::Pending, $subscriber->getStatus());

        $proofs = $this->stores->forSubscriber((int) $subscriber->getId());
        self::assertCount(1, $proofs);
        self::assertSame('I agree to receive the newsletter', $proofs[0]->getText());
        self::assertSame('3', $proofs[0]->getVersion());
        self::assertSame('203.0.113.0', $proofs[0]->getIp(), 'the address is made too coarse to point at a person');
        self::assertSame('form', $proofs[0]->getSource());

        self::assertSame(['fr'], array_keys($this->stores->lists), 'the list of the site exists');
        self::assertSame('la lettre', $this->stores->lists['fr']->getName());
    }

    public function testWithoutAContextTheSourceIsTheFormAndNoAddressIsKept(): void
    {
        $subscriptions = $this->subscriptions();
        $subscriptions->subscribe(['email' => 'ada@example.org']);

        $proof = $this->stores->consents[0];
        self::assertSame('form', $proof->getSource());
        self::assertNull($proof->getIp());
    }

    public function testAnImportIsNotAFormAndSaysSo(): void
    {
        $subscriptions = $this->subscriptions();
        $subscriptions->subscribe(['email' => 'ada@example.org'], new SubscriptionContext(null, 'import'));

        self::assertSame('import', $this->stores->byEmail('ada@example.org', 'fr')?->getSource());
        self::assertSame('import', $this->stores->consents[0]->getSource());
    }

    public function testAskingAgainBeforeConfirmingSendsTheMailAgainButIsNoNewConsent(): void
    {
        $subscriptions = $this->subscriptions();
        $subscriptions->subscribe(['email' => 'ada@example.org']);
        $subscriptions->subscribe(['email' => 'ada@example.org']);

        self::assertCount(2, $this->sent);
        self::assertCount(1, $this->stores->consents);
    }

    public function testSomeoneWhoLeftAndComesBackAgreesAgainAndIsNoLongerUnsubscribed(): void
    {
        $subscriptions = $this->subscriptions();
        $subscriptions->subscribe(['email' => 'ada@example.org']);
        $subscriber = $this->stores->byEmail('ada@example.org', 'fr');
        self::assertNotNull($subscriber);
        $token = (string) $subscriber->getConfirmationToken();
        $subscriptions->confirm($token);
        self::assertSame(SubscriberStatus::Confirmed, $subscriber->getStatus());

        $subscriber->generateConfirmationToken();
        $subscriptions->unsubscribe((string) $subscriber->getConfirmationToken());
        self::assertSame(SubscriberStatus::Unsubscribed, $subscriber->getStatus());
        self::assertNotNull($subscriber->getUnsubscribedAt());

        $subscriptions->subscribe(['email' => 'ada@example.org']);

        self::assertNull($subscriber->getUnsubscribedAt());
        self::assertCount(2, $this->stores->consents);
    }

    public function testARejectedAddressIsNotWrittenToAndTheVisitorIsNotTold(): void
    {
        $subscriptions = $this->subscriptions();
        $subscriptions->subscribe(['email' => 'bounce@example.org']);
        $subscriber = $this->stores->byEmail('bounce@example.org', 'fr');
        self::assertNotNull($subscriber);
        $subscriber->reject();
        $before = count($this->sent);

        $result = $subscriptions->subscribe(['email' => 'bounce@example.org']);

        self::assertTrue($result->success, 'the answer is the one of any other address');
        self::assertCount($before, $this->sent, 'nothing is sent');
        self::assertSame(SubscriberStatus::Rejected, $subscriber->getStatus());
    }
}
