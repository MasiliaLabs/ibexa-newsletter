<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Tests\Campaign;

use Doctrine\ORM\EntityManagerInterface;
use InvalidArgumentException;
use Masilia\IbexaNewsletter\Campaign\CampaignRenderer;
use Masilia\IbexaNewsletter\Campaign\CampaignSender;
use Masilia\IbexaNewsletter\Campaign\CampaignStatus;
use Masilia\IbexaNewsletter\Campaign\ContentItems;
use Masilia\IbexaNewsletter\Campaign\InvalidCampaignChange;
use Masilia\IbexaNewsletter\Campaign\Message\SendBatch;
use Masilia\IbexaNewsletter\Campaign\Message\SendCampaign;
use Masilia\IbexaNewsletter\Campaign\ScopeRunner;
use Masilia\IbexaNewsletter\Campaign\SendingSettings;
use Masilia\IbexaNewsletter\Persistence\DoctrineCampaignStore;
use Masilia\IbexaNewsletter\Persistence\DoctrineDeliveryStore;
use Masilia\IbexaNewsletter\Persistence\DoctrineSubscriberDirectory;
use Masilia\IbexaNewsletter\Persistence\DoctrineSubscriberStore;
use Masilia\IbexaNewsletter\Persistence\Entity\Campaign;
use Masilia\IbexaNewsletter\Persistence\Entity\Subscriber;
use Masilia\IbexaNewsletter\Subscription\SubscriptionMailer;
use Masilia\IbexaNewsletter\Subscription\Subscriptions;
use Masilia\IbexaNewsletter\Tests\Support\CountingMailer;
use Masilia\IbexaNewsletter\Tests\Support\RecordingBus;
use Masilia\IbexaNewsletter\Tests\Support\TestDatabase;
use Masilia\IbexaNewsletter\Tests\Support\TestSettings;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Messenger\Stamp\DelayStamp;
use Symfony\Component\Mime\Email;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\RequestContext;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

/** A campaign going out, on a real (SQLite) database, a recording bus and a mailer that keeps what it is given. */
final class CampaignSenderTest extends TestCase
{
    private EntityManagerInterface $em;

    private DoctrineCampaignStore $campaigns;

    private DoctrineDeliveryStore $deliveries;

    private DoctrineSubscriberStore $subscribers;

    private CountingMailer $mailer;

    private RecordingBus $bus;

    private CampaignSender $sender;

    protected function setUp(): void
    {
        $this->em = TestDatabase::entityManager();
        $this->campaigns = new DoctrineCampaignStore($this->em);
        $this->deliveries = new DoctrineDeliveryStore($this->em);
        $this->subscribers = new DoctrineSubscriberStore($this->em);
        $this->sender = $this->sender(['@MasiliaIbexaNewsletter/emails/newsletter/campaign.html.twig' => '<p>{{ subject }}</p><a href="{{ unsubscribe_url }}">Leave</a>']);
    }

    /** @param array<string, string> $templates */
    private function sender(array $templates, int $batchSize = 2): CampaignSender
    {
        $this->mailer = new CountingMailer();
        $this->bus = new RecordingBus();
        $provider = TestSettings::fromParameters(['masilia_ibexa_newsletter:from_address' => 'news@example.org', 'masilia_ibexa_newsletter:list_id' => 'fr']);
        $urls = new class implements UrlGeneratorInterface {
            public function generate(string $name, array $parameters = [], int $referenceType = self::ABSOLUTE_PATH): string
            {
                return 'https://site.test/subscription/unsubscribe/'.$parameters['token'];
            }

            public function setContext(RequestContext $context): void
            {
            }

            public function getContext(): RequestContext
            {
                return new RequestContext();
            }
        };
        $twig = new Environment(new ArrayLoader($templates));
        $subscriptions = new Subscriptions($this->subscribers, new SubscriptionMailer($this->mailer, $twig, $provider), $urls, $provider, new NullLogger());
        $scope = new class implements ScopeRunner {
            public function run(string $siteaccess, callable $callback): mixed
            {
                return $callback();
            }
        };
        $items = new class implements ContentItems {
            public function for(Campaign $campaign): array
            {
                return [];
            }
        };
        $renderer = new CampaignRenderer($scope, $twig, $items, $provider, $subscriptions, $urls, new \Masilia\IbexaNewsletter\Campaign\RouterSiteBase($urls));

        return new CampaignSender($this->campaigns, $this->deliveries, new DoctrineSubscriberDirectory($this->em), $renderer, $this->mailer, $this->bus, new SendingSettings(batchSize: $batchSize, messagesPerMinute: 60, maxAttempts: 3), new NullLogger());
    }

    private function confirmed(string $email, string $list = 'fr'): Subscriber
    {
        $subscriber = (new Subscriber())->setEmail($email)->setListId($list)->setConfirmed(true);
        $this->subscribers->add($subscriber);

        return $subscriber;
    }

    private function campaign(): Campaign
    {
        $campaign = new Campaign('May', 'News of May', 'fr', 'site_fr');
        $this->campaigns->add($campaign);

        return $campaign;
    }

    /** Runs the messages the way a worker would, until nothing is left; returns what was handled. */
    private function work(Campaign $campaign): int
    {
        $handled = 0;
        while (($message = array_shift($this->bus->dispatched)?->getMessage()) !== null && $handled < 50) {
            ++$handled;
            if ($message instanceof SendCampaign) {
                $this->sender->begin($message->campaignId);
            } elseif ($message instanceof SendBatch) {
                $this->sender->next($message->campaignId, $this->sender->processBatch($message->campaignId, $message->afterId));
            }
        }

        return $handled;
    }

    /** @return list<string> */
    private function recipients(): array
    {
        $to = array_map(static fn ($m): string => $m instanceof Email ? $m->getTo()[0]->getAddress() : '', $this->mailer->messages);
        sort($to);

        return $to;
    }

    public function testQueuingMarksTheCampaignAsGoingOutAndQueuesTheMessageThatListsThePeople(): void
    {
        $campaign = $this->campaign();

        $this->sender->queue($campaign);

        self::assertSame(CampaignStatus::Sending, $campaign->getStatus());
        self::assertInstanceOf(SendCampaign::class, $this->bus->messages()[0]);
        self::assertSame(0, $this->mailer->sent, 'nothing is written by the one who queues');
    }

    public function testEveryConfirmedPersonOfTheListGetsOneMailAndTheCampaignCloses(): void
    {
        foreach (['a', 'b', 'c', 'd', 'e'] as $name) {
            $this->confirmed($name.'@example.org');
        }
        $this->confirmed('other-list@example.org', 'en');
        $this->subscribers->add((new Subscriber())->setEmail('pending@example.org')->setListId('fr'));
        $campaign = $this->campaign();

        $this->sender->queue($campaign);
        $this->work($campaign);

        self::assertSame(['a@example.org', 'b@example.org', 'c@example.org', 'd@example.org', 'e@example.org'], $this->recipients());
        self::assertSame(CampaignStatus::Sent, $campaign->getStatus());
        self::assertNotNull($campaign->getFinishedAt());
        self::assertSame(['pending' => 0, 'sending' => 0, 'sent' => 5, 'failed' => 0, 'skipped' => 0], $this->deliveries->counts((int) $campaign->getId()));
    }

    public function testTheMailHasTheHeadersThatLetAClientOfferUnsubscribe(): void
    {
        $this->confirmed('a@example.org');
        $campaign = $this->campaign();
        $this->sender->queue($campaign);
        $this->work($campaign);

        $mail = $this->mailer->messages[0];
        self::assertInstanceOf(Email::class, $mail);
        $token = $this->subscribers->byEmail('a@example.org', 'fr')?->getConfirmationToken();
        self::assertSame('<https://site.test/subscription/unsubscribe/'.$token.'>', $mail->getHeaders()->get('List-Unsubscribe')?->getBodyAsString());
        self::assertSame('List-Unsubscribe=One-Click', $mail->getHeaders()->get('List-Unsubscribe-Post')?->getBodyAsString());
        self::assertSame('News of May', $mail->getSubject());
        self::assertStringContainsString('Leave', (string) $mail->getHtmlBody());
    }

    public function testABatchHandledTwiceWritesEachMailOnce(): void
    {
        foreach (['a', 'b', 'c'] as $name) {
            $this->confirmed($name.'@example.org');
        }
        $campaign = $this->campaign();
        $this->sender->queue($campaign);
        $this->bus->dispatched = [];
        $this->sender->begin((int) $campaign->getId());

        $first = $this->sender->processBatch((int) $campaign->getId(), 0);
        $again = $this->sender->processBatch((int) $campaign->getId(), 0);

        self::assertSame(2, $first->sent);
        self::assertSame(1, $again->sent, 'the second try finds only the one that still waits: the two written are not written again');
        self::assertSame(['a@example.org', 'b@example.org', 'c@example.org'], $this->recipients(), 'nobody has two');
    }

    public function testTwoWorkersOnTheSameLineWriteItOnce(): void
    {
        $this->confirmed('a@example.org');
        $campaign = $this->campaign();
        $this->sender->queue($campaign);
        $this->bus->dispatched = [];
        $this->sender->begin((int) $campaign->getId());
        $line = $this->deliveries->pending((int) $campaign->getId(), 1)[0];
        $this->deliveries->claim($line); // the other worker got it first

        $outcome = $this->sender->processBatch((int) $campaign->getId(), 0);

        self::assertSame(0, $this->mailer->sent);
        self::assertSame(0, $outcome->sent);
    }

    public function testSomeoneWhoLeftAfterTheCampaignWasPreparedIsNotWrittenTo(): void
    {
        $this->confirmed('a@example.org');
        $leaver = $this->confirmed('left@example.org');
        $campaign = $this->campaign();
        $this->sender->queue($campaign);
        $this->bus->dispatched = [];
        $this->sender->begin((int) $campaign->getId());
        $leaver->unsubscribe();
        $this->subscribers->save();

        $outcome = $this->sender->processBatch((int) $campaign->getId(), 0);

        self::assertSame(['a@example.org'], $this->recipients());
        self::assertSame([1, 1], [$outcome->sent, $outcome->skipped]);
    }

    public function testAMailThatFailsIsKeptWithItsReasonTheOthersGoOutAndARetryWritesItAgain(): void
    {
        foreach (['a', 'b', 'c'] as $name) {
            $this->confirmed($name.'@example.org');
        }
        $this->mailer->refuses = ['b@example.org'];
        $campaign = $this->campaign();
        $this->sender->queue($campaign);
        $this->work($campaign);

        $counts = $this->deliveries->counts((int) $campaign->getId());
        self::assertSame([2, 1], [$counts['sent'], $counts['failed']]);
        self::assertStringContainsString('Connection refused for b@example.org', (string) $this->deliveries->failed((int) $campaign->getId())[0]->getError());
        self::assertSame(CampaignStatus::Sent, $campaign->getStatus());

        $this->mailer->refuses = [];
        self::assertSame(1, $this->sender->retry($campaign));
        self::assertSame(CampaignStatus::Sending, $campaign->getStatus());
        $this->work($campaign);

        self::assertSame(['a@example.org', 'b@example.org', 'c@example.org'], $this->recipients());
        self::assertSame(CampaignStatus::Sent, $campaign->getStatus());
    }

    public function testRetryingWhenNothingFailedDoesNothing(): void
    {
        $this->confirmed('a@example.org');
        $campaign = $this->campaign();
        $this->sender->queue($campaign);
        $this->work($campaign);
        $this->bus->dispatched = [];

        self::assertSame(0, $this->sender->retry($campaign));
        self::assertSame(CampaignStatus::Sent, $campaign->getStatus());
        self::assertSame([], $this->bus->dispatched);
    }

    public function testACampaignThatCannotBeMadeFailsEveryLineWithTheReasonAndSendsNothing(): void
    {
        $this->confirmed('a@example.org');
        $this->confirmed('b@example.org');
        $campaign = $this->campaign();
        $this->sender = $this->sender([]); // no template at all
        $this->sender->queue($campaign);
        $this->work($campaign);

        self::assertSame(0, $this->mailer->sent);
        self::assertSame(2, $this->deliveries->counts((int) $campaign->getId())['failed']);
        self::assertNotNull($this->deliveries->failed((int) $campaign->getId())[0]->getError());
    }

    public function testCancellingStopsWhatIsLeftAndKeepsWhatWasSent(): void
    {
        foreach (['a', 'b', 'c', 'd'] as $name) {
            $this->confirmed($name.'@example.org');
        }
        $campaign = $this->campaign();
        $this->sender->queue($campaign);
        $this->bus->dispatched = [];
        $this->sender->begin((int) $campaign->getId());
        $this->sender->processBatch((int) $campaign->getId(), 0);

        self::assertSame(2, $this->sender->cancel($campaign));

        self::assertSame(CampaignStatus::Cancelled, $campaign->getStatus());
        self::assertSame(['pending' => 0, 'sending' => 0, 'sent' => 2, 'failed' => 0, 'skipped' => 2], $this->deliveries->counts((int) $campaign->getId()));
        $outcome = $this->sender->processBatch((int) $campaign->getId(), 0);
        self::assertSame([0, false], [$outcome->sent, $outcome->more]);
        self::assertSame(2, $this->mailer->sent);
    }

    public function testNextQueuesTheFollowingBatchAfterTheTimeThatKeepsThePace(): void
    {
        $this->confirmed('a@example.org');
        $campaign = $this->campaign();
        $this->sender->queue($campaign);
        $this->bus->dispatched = [];

        $this->sender->next((int) $campaign->getId(), new \Masilia\IbexaNewsletter\Campaign\BatchOutcome(sent: 2, failed: 1, more: true, lastId: 9));

        $envelope = $this->bus->dispatched[0];
        self::assertEquals(new SendBatch((int) $campaign->getId(), 9), $envelope->getMessage());
        self::assertSame(3000, $envelope->last(DelayStamp::class)?->getDelay(), '3 mails at 60 a minute: 3 seconds');

        $this->bus->dispatched = [];
        $this->sender->next((int) $campaign->getId(), new \Masilia\IbexaNewsletter\Campaign\BatchOutcome());
        self::assertSame([], $this->bus->dispatched, 'nothing more to do: nothing queued');
    }

    public function testATestGoesToTheAddressesMarkedAsATestWithoutAPersonalLinkAndRecordsNothing(): void
    {
        $this->confirmed('a@example.org');
        $campaign = $this->campaign();

        self::assertSame(2, $this->sender->sendTest($campaign, ['me@example.org', ' ME@example.org ', 'you@example.org']));

        $mail = $this->mailer->messages[0];
        self::assertInstanceOf(Email::class, $mail);
        self::assertSame('[Test] News of May', $mail->getSubject());
        self::assertNull($mail->getHeaders()->get('List-Unsubscribe'));
        self::assertSame(['pending' => 0, 'sending' => 0, 'sent' => 0, 'failed' => 0, 'skipped' => 0], $this->deliveries->counts((int) $campaign->getId()));
        self::assertSame(CampaignStatus::Draft, $campaign->getStatus());
    }

    public function testATestNeedsOneToFiveAddressesThatAreAddresses(): void
    {
        $campaign = $this->campaign();

        foreach ([[], ['not-an-address'], ['a@x.org', 'b@x.org', 'c@x.org', 'd@x.org', 'e@x.org', 'f@x.org']] as $addresses) {
            try {
                $this->sender->sendTest($campaign, $addresses);
                self::fail('Refused.');
            } catch (InvalidArgumentException) {
                self::assertSame(0, $this->mailer->sent);
            }
        }
    }

    public function testACampaignThatIsOverCannotBeQueuedAgain(): void
    {
        $campaign = $this->campaign();
        $campaign->cancel();

        $this->expectException(InvalidCampaignChange::class);
        $this->sender->queue($campaign);
    }

    public function testThePaceIsTheTimeTheMailsOfABatchWouldTake(): void
    {
        $settings = new SendingSettings(messagesPerMinute: 120);

        self::assertSame(500, $settings->delayMilliseconds(1));
        self::assertSame(25_000, $settings->delayMilliseconds(50));
        self::assertSame(0, $settings->delayMilliseconds(0));
        self::assertSame(0, (new SendingSettings(messagesPerMinute: 0))->delayMilliseconds(50), '0 is no limit');
    }
}
