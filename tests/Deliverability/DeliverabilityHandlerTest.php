<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Tests\Deliverability;

use DateTimeImmutable;
use Masilia\Bundle\IbexaNewsletter\Controller\WebhookController;
use Masilia\IbexaNewsletter\Deliverability\DeliverabilityHandler;
use Masilia\IbexaNewsletter\Deliverability\DeliverabilitySettings;
use Masilia\IbexaNewsletter\Deliverability\GenericWebhook;
use Masilia\IbexaNewsletter\Deliverability\PostmarkWebhook;
use Masilia\IbexaNewsletter\Deliverability\ProviderEvent;
use Masilia\IbexaNewsletter\Persistence\DoctrineDeliveryStore;
use Masilia\IbexaNewsletter\Persistence\DoctrineEventStore;
use Masilia\IbexaNewsletter\Persistence\DoctrineSubscriberDirectory;
use Masilia\IbexaNewsletter\Persistence\DoctrineSubscriberStore;
use Masilia\IbexaNewsletter\Persistence\Entity\Subscriber;
use Masilia\IbexaNewsletter\Subscription\SubscriberStatus;
use Masilia\IbexaNewsletter\Tests\Support\TestDatabase;
use Masilia\IbexaNewsletter\Tracking\EventType;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\HttpFoundation\Request;

final class DeliverabilityHandlerTest extends TestCase
{
    private DoctrineSubscriberStore $subscribers;

    private DoctrineDeliveryStore $deliveries;

    private DoctrineEventStore $events;

    private DeliverabilityHandler $handler;

    protected function setUp(): void
    {
        $em = TestDatabase::entityManager();
        $this->subscribers = new DoctrineSubscriberStore($em);
        $this->deliveries = new DoctrineDeliveryStore($em);
        $this->events = new DoctrineEventStore($em);
        $this->handler = new DeliverabilityHandler(new DoctrineSubscriberDirectory($em), $this->subscribers, $this->deliveries, $this->events, new DeliverabilitySettings('secret', 3, 30), new NullLogger());
    }

    private function person(string $email, string $list = 'fr'): Subscriber
    {
        $subscriber = (new Subscriber())->setEmail($email)->setListId($list)->setConfirmed(true);
        $this->subscribers->add($subscriber);

        return $subscriber;
    }

    public function testAHardBounceAndAComplaintRefuseTheAddressInEveryListAndStopWhatWaitsForIt(): void
    {
        $fr = $this->person('a@x.test');
        $en = $this->person('A@x.test', 'en');
        $other = $this->person('b@x.test');
        $this->deliveries->prepare(1, 'fr');

        $refused = $this->handler->apply([new ProviderEvent(EventType::HardBounce, 'a@X.test'), new ProviderEvent(EventType::Complaint, 'b@x.test')]);

        self::assertSame(3, $refused);
        foreach ([$fr, $en, $other] as $subscriber) {
            self::assertSame(SubscriberStatus::Rejected, $subscriber->getStatus());
        }
        self::assertSame(['pending' => 0, 'sending' => 0, 'sent' => 0, 'failed' => 0, 'skipped' => 2], $this->deliveries->counts(1), 'nothing is written to them any more');
    }

    public function testSoftBouncesAreCountedAndTheThirdInTheWindowRefuses(): void
    {
        $person = $this->person('a@x.test');
        $soft = new ProviderEvent(EventType::SoftBounce, 'a@x.test');

        self::assertSame(0, $this->handler->apply([$soft]));
        self::assertSame(0, $this->handler->apply([$soft]));
        self::assertSame(SubscriberStatus::Confirmed, $person->getStatus());
        self::assertSame(1, $this->handler->apply([$soft]));
        self::assertSame(SubscriberStatus::Rejected, $person->getStatus());
        self::assertSame(0, $this->handler->apply([$soft]), 'already refused: counted once');
    }

    public function testOldSoftBouncesDoNotCount(): void
    {
        $person = $this->person('a@x.test');
        $old = new ProviderEvent(EventType::SoftBounce, 'a@x.test', new DateTimeImmutable('-90 days'));

        $this->handler->apply([$old, $old, $old, $old]);

        self::assertSame(SubscriberStatus::Confirmed, $person->getStatus());
    }

    public function testAnEventIsKeptWithTheCampaignWhoseMailItWasAbout(): void
    {
        $person = $this->person('a@x.test');
        $this->deliveries->prepare(4, 'fr');
        $line = $this->deliveries->pending(4, 1)[0];
        $line->markSent();
        $this->deliveries->save();

        $this->handler->apply([new ProviderEvent(EventType::SoftBounce, 'a@x.test')]);

        self::assertSame(4, $this->deliveries->latestCampaignFor((int) $person->getId()));
        self::assertSame(1, $this->events->counts(4)['soft_bounce']['total']);
    }

    public function testAnAddressNobodyHasIsLeftAlone(): void
    {
        self::assertSame(0, $this->handler->apply([new ProviderEvent(EventType::HardBounce, 'nobody@x.test')]));
    }

    private function controller(string $secret): WebhookController
    {
        return new WebhookController([new GenericWebhook(), new PostmarkWebhook()], new DeliverabilitySettings($secret), $this->handler);
    }

    public function testTheWebhookIsOffWithoutASecretRefusesAForgedCallAndAcceptsASignedOne(): void
    {
        $person = $this->person('a@x.test');
        $body = '{"type":"hard_bounce","email":"a@x.test"}';
        $signed = static fn (): Request => Request::create('/newsletter/webhook/generic', 'POST', [], [], [], ['HTTP_X_NEWSLETTER_SIGNATURE' => 'sha256='.hash_hmac('sha256', $body, 'secret')], $body);

        self::assertSame(404, $this->controller('')($signed(), 'generic')->getStatusCode(), 'off without a secret');
        self::assertSame(404, $this->controller('secret')($signed(), 'unknown')->getStatusCode());
        self::assertSame(401, $this->controller('secret')(Request::create('/x', 'POST', [], [], [], [], $body), 'generic')->getStatusCode());
        self::assertSame(SubscriberStatus::Confirmed, $person->getStatus());

        $response = $this->controller('secret')($signed(), 'generic');
        self::assertSame(202, $response->getStatusCode());
        self::assertSame(['events' => 1, 'refused' => 1], json_decode((string) $response->getContent(), true));
        self::assertSame(SubscriberStatus::Rejected, $person->getStatus());
    }

    public function testAnUnreadableBodyIs400AndTheQueryTokenOpensPostmark(): void
    {
        $call = static fn (string $body, string $query): Request => Request::create('/newsletter/webhook/postmark?'.$query, 'POST', [], [], [], [], $body);

        self::assertSame(400, $this->controller('secret')($call('nope', 'token=secret'), 'postmark')->getStatusCode());
        self::assertSame(401, $this->controller('secret')($call('{}', 'token=wrong'), 'postmark')->getStatusCode());
        self::assertSame(202, $this->controller('secret')($call('{"RecordType":"Delivery","Email":"a@x.test"}', 'token=secret'), 'postmark')->getStatusCode());
    }

    public function testAnEnvironmentVariableThatIsNotSetTurnsTheWebhookOffInsteadOfBreakingTheContainer(): void
    {
        self::assertSame('', (new DeliverabilitySettings(null))->webhookSecret);
        self::assertSame(404, $this->controller('')(Request::create('/x', 'POST', [], [], [], [], '{}'), 'generic')->getStatusCode());
    }
}
