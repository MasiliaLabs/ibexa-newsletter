<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Tests\Support;

use Doctrine\ORM\EntityManagerInterface;
use Ibexa\Contracts\Core\Repository\ContentService;
use Masilia\IbexaNewsletter\Admin\CampaignAdmin;
use Masilia\IbexaNewsletter\Admin\ContentNames;
use Masilia\IbexaNewsletter\Admin\ListAdmin;
use Masilia\IbexaNewsletter\Campaign\CampaignRenderer;
use Masilia\IbexaNewsletter\Campaign\CampaignSender;
use Masilia\IbexaNewsletter\Campaign\ContentItems;
use Masilia\IbexaNewsletter\Campaign\RegistrySiteGroups;
use Masilia\IbexaNewsletter\Campaign\ScopeRunner;
use Masilia\IbexaNewsletter\Campaign\SendingSettings;
use Masilia\IbexaNewsletter\Persistence\DoctrineCampaignStore;
use Masilia\IbexaNewsletter\Persistence\DoctrineDeliveryStore;
use Masilia\IbexaNewsletter\Persistence\DoctrineEventStore;
use Masilia\IbexaNewsletter\Persistence\DoctrineListSiteStore;
use Masilia\IbexaNewsletter\Persistence\DoctrineListStore;
use Masilia\IbexaNewsletter\Persistence\DoctrineSubscriberDirectory;
use Masilia\IbexaNewsletter\Persistence\DoctrineSubscriberStore;
use Masilia\IbexaNewsletter\Persistence\Entity\Campaign;
use Masilia\IbexaNewsletter\Persistence\Entity\Subscriber;
use Masilia\IbexaNewsletter\Security\NewsletterAccess;
use Masilia\IbexaNewsletter\Stats\Dashboard;
use Masilia\IbexaNewsletter\Subscription\SubscriptionMailer;
use Masilia\IbexaNewsletter\Subscription\Subscriptions;
use Psr\Log\NullLogger;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\RequestContext;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

/** Everything a campaign needs, wired over SQLite, a recording bus and a mailer that keeps what it is given: for the tests of the admin of the campaigns. */
final class CampaignWorld
{
    public EntityManagerInterface $em;

    public DoctrineCampaignStore $campaigns;

    public DoctrineDeliveryStore $deliveries;

    public DoctrineSubscriberStore $subscribers;

    public DoctrineListStore $lists;

    public CountingMailer $mailer;

    public RecordingBus $bus;

    public CampaignSender $sender;

    public CampaignAdmin $admin;

    public DoctrineEventStore $events;

    public Dashboard $dashboard;

    public FakeSiteLists $sites;

    public CampaignRenderer $renderer;

    public FakeChoices $choices;

    public DoctrineListSiteStore $links;

    private readonly DoctrineSubscriberDirectory $directory;

    public function __construct(ContentService $contents, int $confirmAbove = 1000, ?NewsletterAccess $access = null, array $sites = ['site' => 'fr', 'site_fr' => 'fr'], array $fallbacks = [], bool $mailTemplate = true)
    {
        $this->em = TestDatabase::entityManager();
        $this->sites = new FakeSiteLists($sites, $fallbacks);
        $this->campaigns = new DoctrineCampaignStore($this->em);
        $this->deliveries = new DoctrineDeliveryStore($this->em);
        $this->subscribers = new DoctrineSubscriberStore($this->em);
        $this->lists = new DoctrineListStore($this->em);
        $this->events = new DoctrineEventStore($this->em);
        $this->mailer = new CountingMailer();
        $this->bus = new RecordingBus();
        $directory = new DoctrineSubscriberDirectory($this->em);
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
        $twig = new Environment(new ArrayLoader($mailTemplate ? ['@ibexadesign/emails/newsletter/campaign.html.twig' => '<p>{{ subject }}</p><a href="{{ unsubscribe_url }}">Leave</a>'] : []));
        $subscriptions = new Subscriptions($this->subscribers, new SubscriptionMailer($this->mailer, $twig, $provider), $urls, $provider, new NullLogger());
        $renderer = $this->renderer = new CampaignRenderer(new class implements ScopeRunner {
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
        $settings = new SendingSettings(batchSize: 2, messagesPerMinute: 60, confirmAbove: $confirmAbove);
        $this->sender = new CampaignSender($this->campaigns, $this->deliveries, $directory, $renderer, $this->mailer, $this->bus, $settings, new NullLogger());
        $this->links = new DoctrineListSiteStore($this->em);
        $this->directory = $directory;
        $this->admin = new CampaignAdmin($this->campaigns, $this->deliveries, $this->lists, $directory, $this->choices = new FakeChoices(array_keys($sites)), $this->sites, $renderer, $this->sender, $settings, new ContentNames($contents), $this->events, $access ?? new FakeAccess());
        foreach (array_unique($sites) as $list) {
            $this->lists->ensure($list, strtoupper($list));
        }
        $this->dashboard = new Dashboard($this->campaigns, $this->deliveries, $this->events, $directory, $this->lists, $access ?? new FakeAccess());
    }

    public function confirmed(string $email): Subscriber
    {
        $subscriber = (new Subscriber())->setEmail($email)->setListId('fr')->setConfirmed(true);
        $this->subscribers->add($subscriber);

        return $subscriber;
    }

    /** @return array<string, mixed> */
    public static function valid(): array
    {
        return ['name' => 'May', 'subject' => 'News of May', 'preheader' => 'Read it', 'list' => 'fr', 'siteaccess' => 'site_fr', 'intro' => "Hello.\n\nBye.", 'contents' => [3, '4', 3, 0, 'x']];
    }

    /** The admin of the lists over the same stores, for a role (no limitation by default). */
    public function listAdmin(?NewsletterAccess $access = null): ListAdmin
    {
        return new ListAdmin($this->lists, $this->directory, $this->sites, $access ?? new FakeAccess(), $this->links, $this->choices, new RegistrySiteGroups($this->choices));
    }
}
