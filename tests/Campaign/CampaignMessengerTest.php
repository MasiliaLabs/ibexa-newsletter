<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Tests\Campaign;

use Doctrine\ORM\EntityManagerInterface;
use Masilia\IbexaNewsletter\Campaign\CampaignRenderer;
use Masilia\IbexaNewsletter\Campaign\CampaignSender;
use Masilia\IbexaNewsletter\Campaign\CampaignStatus;
use Masilia\IbexaNewsletter\Campaign\ContentItems;
use Masilia\IbexaNewsletter\Campaign\Handler\SendBatchHandler;
use Masilia\IbexaNewsletter\Campaign\Handler\SendCampaignHandler;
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
use Masilia\IbexaNewsletter\Tests\Support\TestDatabase;
use Masilia\IbexaNewsletter\Tests\Support\TestSettings;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Psr\Log\NullLogger;
use Stringable;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\Messenger\Handler\HandlersLocator;
use Symfony\Component\Messenger\MessageBus;
use Symfony\Component\Messenger\Middleware\DispatchAfterCurrentBusMiddleware;
use Symfony\Component\Messenger\Middleware\HandleMessageMiddleware;
use Symfony\Component\Messenger\Middleware\SendMessageMiddleware;
use Symfony\Component\Messenger\Stamp\ReceivedStamp;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;
use Symfony\Component\Messenger\Transport\Sender\SendersLocator;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\RequestContext;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

/**
 * A campaign through a real Messenger bus: with a transport in memory (the messages are queued, a "worker" handles them one by one)
 * and with none routed (everything is handled at once, in the process, and the log says so).
 */
final class CampaignMessengerTest extends TestCase
{
    private EntityManagerInterface $em;

    private CountingMailer $mailer;

    private InMemoryTransport $transport;

    /** @var list<string> */
    private array $warnings = [];

    private function wire(bool $routed): array
    {
        $this->em = TestDatabase::entityManager();
        $campaigns = new DoctrineCampaignStore($this->em);
        $subscribers = new DoctrineSubscriberStore($this->em);
        $this->mailer = new CountingMailer();
        $this->transport = new InMemoryTransport();
        $provider = TestSettings::fromParameters(['masilia_ibexa_newsletter:from_address' => 'news@example.org', 'masilia_ibexa_newsletter:list_id' => 'fr']);
        $urls = new class implements UrlGeneratorInterface {
            public function generate(string $name, array $parameters = [], int $referenceType = self::ABSOLUTE_PATH): string
            {
                return 'https://site.test/u/'.$parameters['token'];
            }

            public function setContext(RequestContext $context): void
            {
            }

            public function getContext(): RequestContext
            {
                return new RequestContext();
            }
        };
        $twig = new Environment(new ArrayLoader(['@MasiliaIbexaNewsletter/emails/newsletter/campaign.html.twig' => '<p>{{ subject }}</p>']));
        $subscriptions = new Subscriptions($subscribers, new SubscriptionMailer($this->mailer, $twig, $provider), $urls, $provider, new NullLogger());
        $renderer = new CampaignRenderer(new class implements ScopeRunner {
            public function run(string $siteaccess, callable $callback): mixed
            {
                return $callback();
            }
        }, $twig, new class implements ContentItems {
            public function for(Campaign $campaign): array
            {
                return [];
            }
        }, $provider, $subscriptions, $urls, new \Masilia\IbexaNewsletter\Campaign\RouterSiteBase($urls));
        $logger = new class($this->warnings) extends AbstractLogger {
            /** @param list<string> $warnings */
            public function __construct(private array &$warnings)
            {
            }

            public function log($level, string|Stringable $message, array $context = []): void
            {
                if ($level === 'warning') {
                    $this->warnings[] = (string) $message;
                }
            }
        };

        $handlers = [];
        $bus = new MessageBus([
            new DispatchAfterCurrentBusMiddleware(),
            new SendMessageMiddleware(new SendersLocator($routed ? [SendBatch::class => ['async'], SendCampaign::class => ['async']] : [], new ServiceLocator(['async' => fn (): InMemoryTransport => $this->transport]))),
            new HandleMessageMiddleware(new HandlersLocator([
                SendCampaign::class => [static function (SendCampaign $m) use (&$handlers): void {
                    $handlers['campaign']($m);
                }],
                SendBatch::class => [static function (SendBatch $m) use (&$handlers): void {
                    $handlers['batch']($m);
                }],
            ])),
        ]);
        $sender = new CampaignSender($campaigns, new DoctrineDeliveryStore($this->em), new DoctrineSubscriberDirectory($this->em), $renderer, $this->mailer, $bus, new SendingSettings(batchSize: 2, messagesPerMinute: 0), $logger);
        $handlers['campaign'] = new SendCampaignHandler($sender);
        $handlers['batch'] = new SendBatchHandler($sender);

        for ($i = 1; $i <= 5; ++$i) {
            $subscribers->add((new Subscriber())->setEmail("p{$i}@example.org")->setListId('fr')->setConfirmed(true));
        }
        $campaign = new Campaign('May', 'News', 'fr', 'site');
        $campaigns->add($campaign);

        return [$sender, $campaign, $bus];
    }

    public function testWithATransportTheMessagesWaitInTheQueueAndAWorkerHandlesThemOneByOne(): void
    {
        [$sender, $campaign, $bus] = $this->wire(true);

        $sender->queue($campaign);
        self::assertCount(1, $this->transport->getSent(), 'one message: the campaign');
        self::assertSame(0, $this->mailer->sent, 'nothing is written in the process that queued');
        self::assertSame([], $this->warnings, 'a routed transport is not worth a warning');

        $handled = 0;
        while (($envelopes = $this->transport->get()) !== [] && $handled < 20) {
            foreach ($envelopes as $envelope) {
                $bus->dispatch($envelope->with(new ReceivedStamp('async')));
                $this->transport->ack($envelope);
                ++$handled;
            }
        }

        self::assertSame(5, $this->mailer->sent);
        self::assertSame(CampaignStatus::Sent, $campaign->getStatus());
        self::assertSame(1 + 3 + 1, $handled, 'the campaign, three batches of 2, 2 and 1, and the one that finds nobody left');
    }

    public function testWithoutATransportEverythingIsHandledAtOnceWithoutStackingBatchesAndTheLogSaysSo(): void
    {
        [$sender, $campaign] = $this->wire(false);

        $sender->queue($campaign);

        self::assertSame(5, $this->mailer->sent);
        self::assertSame(CampaignStatus::Sent, $campaign->getStatus());
        self::assertNotSame([], $this->warnings);
        self::assertStringContainsString('route the messages', $this->warnings[0]);
    }
}
