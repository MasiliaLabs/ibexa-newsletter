<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Tests\Bundle\Controller;

use Ibexa\Core\MVC\Symfony\Security\Authorization\Attribute;
use Masilia\Bundle\IbexaNewsletter\Controller\AdminApiController;
use Masilia\IbexaNewsletter\Admin\CsvExporter;
use Masilia\IbexaNewsletter\Admin\CsvImporter;
use Masilia\IbexaNewsletter\Admin\ListAdmin;
use Masilia\IbexaNewsletter\Admin\SubscriberAdmin;
use Masilia\IbexaNewsletter\Campaign\RegistrySiteGroups;
use Masilia\IbexaNewsletter\Persistence\DoctrineCampaignStore;
use Masilia\IbexaNewsletter\Persistence\DoctrineConsentStore;
use Masilia\IbexaNewsletter\Persistence\DoctrineDeliveryStore;
use Masilia\IbexaNewsletter\Persistence\DoctrineErasureStore;
use Masilia\IbexaNewsletter\Persistence\DoctrineEventStore;
use Masilia\IbexaNewsletter\Persistence\DoctrineListSiteStore;
use Masilia\IbexaNewsletter\Persistence\DoctrineListStore;
use Masilia\IbexaNewsletter\Persistence\DoctrineSubscriberDirectory;
use Masilia\IbexaNewsletter\Persistence\DoctrineSubscriberStore;
use Masilia\IbexaNewsletter\Persistence\Entity\Subscriber;
use Masilia\IbexaNewsletter\Privacy\SubscriberDataExport;
use Masilia\IbexaNewsletter\Privacy\SubscriberEraser;
use Masilia\IbexaNewsletter\Stats\Dashboard;
use Masilia\IbexaNewsletter\Subscription\SubscriptionMailer;
use Masilia\IbexaNewsletter\Subscription\Subscriptions;
use Masilia\IbexaNewsletter\Tests\Support\CountingMailer;
use Masilia\IbexaNewsletter\Tests\Support\FakeAccess;
use Masilia\IbexaNewsletter\Tests\Support\FakeChoices;
use Masilia\IbexaNewsletter\Tests\Support\FakeSiteLists;
use Masilia\IbexaNewsletter\Tests\Support\TestDatabase;
use Masilia\IbexaNewsletter\Tests\Support\TestSettings;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

/** The API of the admin, through its controller: what each policy lets through, what each answer looks like. */
final class AdminApiControllerTest extends TestCase
{
    private DoctrineSubscriberStore $store;

    private DoctrineListStore $lists;

    private CountingMailer $mailer;

    /**
     * @param list<string> $granted The functions of the module that the user has
     */
    private function controller(array $granted): AdminApiController
    {
        $em = TestDatabase::entityManager();
        $this->store = new DoctrineSubscriberStore($em);
        $this->lists = new DoctrineListStore($em);
        $consents = new DoctrineConsentStore($em);
        $directory = new DoctrineSubscriberDirectory($em);
        $this->mailer = new CountingMailer();
        $settings = TestSettings::fromParameters(['masilia_ibexa_newsletter:from_address' => 'news@example.org']);
        $urls = new class implements UrlGeneratorInterface {
            public function generate(string $name, array $parameters = [], int $referenceType = self::ABSOLUTE_PATH): string
            {
                return 'https://site.test/'.$name;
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
        $subscriptions = new Subscriptions($this->store, new SubscriptionMailer($this->mailer, $twig, $settings), $urls, $settings, new NullLogger(), $consents, $this->lists);

        $controller = new AdminApiController(
            new SubscriberAdmin($directory, $this->store, $this->lists, $subscriptions, new SubscriberEraser($directory, $consents, new DoctrineErasureStore($em)), new SubscriberDataExport($consents), new FakeAccess()),
            new ListAdmin($this->lists, $directory, new FakeSiteLists(), new FakeAccess(), new DoctrineListSiteStore($em), $choices = new FakeChoices(), new RegistrySiteGroups($choices)),
            new CsvImporter($this->store, $consents, $this->lists),
            new CsvExporter(),
            new Dashboard(new DoctrineCampaignStore($em), new DoctrineDeliveryStore($em), new DoctrineEventStore($em), $directory, $this->lists, new FakeAccess()),
        );
        $checker = new readonly class($granted) implements AuthorizationCheckerInterface {
            /** @param list<string> $granted */
            public function __construct(private array $granted)
            {
            }

            public function isGranted(mixed $attribute, mixed $subject = null, ?\Symfony\Component\Security\Core\Authorization\AccessDecision $accessDecision = null): bool
            {
                return $attribute instanceof Attribute && $attribute->module === 'masilia_newsletter' && in_array($attribute->function, $this->granted, true);
            }
        };
        $controller->setContainer(new readonly class($checker) implements ContainerInterface {
            public function __construct(private AuthorizationCheckerInterface $checker)
            {
            }

            public function get(string $id): mixed
            {
                return $this->checker;
            }

            public function has(string $id): bool
            {
                return $id === 'security.authorization_checker';
            }
        });

        return $controller;
    }

    /** @param array<string, mixed> $body */
    private static function json(array $body, string $method = 'POST'): Request
    {
        return new Request([], [], [], [], [], [], json_encode($body, JSON_THROW_ON_ERROR));
    }

    /** @return array<string, mixed> */
    private static function data(\Symfony\Component\HttpFoundation\Response $response): array
    {
        return json_decode((string) $response->getContent(), true, 512, JSON_THROW_ON_ERROR);
    }

    public function testTheListsAreShownWithWhatTheUserMayDo(): void
    {
        $controller = $this->controller(['view_subscribers', 'export_subscribers']);
        $this->lists->ensure('fr', 'FR');

        $data = self::data($controller->lists());

        self::assertFalse($data['canManage']);
        self::assertTrue($data['canExport']);
        self::assertFalse($data['canSend'], 'seeing and exporting do not give the right to write to people');
        self::assertSame('fr', $data['items'][0]['identifier']);
    }

    public function testAWriteWithoutManageIsRefusedAndNothingIsWritten(): void
    {
        $controller = $this->controller(['view_subscribers']);

        try {
            $controller->createList(self::json(['identifier' => 'fr', 'name' => 'FR']));
            self::fail('Refused.');
        } catch (\Symfony\Component\Security\Core\Exception\AccessDeniedException) {
            self::assertNull($this->lists->byIdentifier('fr'));
        }
    }

    public function testAListIsMadeAndAnInvalidOneIsAnswered422WithItsProblems(): void
    {
        $controller = $this->controller(['manage_subscribers']);

        $created = $controller->createList(self::json(['identifier' => 'fr', 'name' => 'FR']));
        $bad = $controller->createList(self::json(['identifier' => 'Not valid', 'name' => '']));
        $again = $controller->createList(self::json(['identifier' => 'fr', 'name' => 'Again']));

        self::assertSame(201, $created->getStatusCode());
        self::assertSame(422, $bad->getStatusCode());
        self::assertSame(['identifier', 'name'], array_column(self::data($bad)['problems'], 'path'));
        self::assertSame(409, $again->getStatusCode());
        self::assertSame('conflict', self::data($again)['error']['code']);
    }

    public function testTheSubscribersAreSearchedByStatusAndAnUnknownStatusIsRefused(): void
    {
        $controller = $this->controller(['view_subscribers']);
        $this->store->add((new Subscriber())->setEmail('a@example.org')->setConfirmed(true));
        $this->store->add((new Subscriber())->setEmail('b@example.org'));

        $data = self::data($controller->search(new Request(['status' => 'pending', 'limit' => '10'])));

        self::assertSame(1, $data['total']);
        self::assertSame('b@example.org', $data['items'][0]['email']);
        self::assertSame('pending', $data['items'][0]['status']);
        self::assertSame(422, $controller->search(new Request(['status' => 'nope']))->getStatusCode());
    }

    public function testASubscriberIsRenamedMovedAskedAgainAndDeleted(): void
    {
        $controller = $this->controller(['manage_subscribers']);
        $this->lists->ensure('en', 'EN');
        $subscriber = (new Subscriber())->setEmail('a@example.org');
        $this->store->add($subscriber);
        $id = (int) $subscriber->getId();

        $row = self::data($controller->update(self::json(['name' => 'Ada', 'list' => 'en']), $id));
        self::assertSame('Ada', $row['name']);
        self::assertSame('en', $row['list']);

        self::assertSame(200, $controller->resendConfirmation($id)->getStatusCode());
        self::assertSame(1, $this->mailer->sent);

        self::assertSame(204, $controller->delete($id)->getStatusCode());
        self::assertSame(404, $controller->delete($id)->getStatusCode());
    }

    public function testTheExportNeedsItsOwnPolicyAndStreamsAFile(): void
    {
        $denied = $this->controller(['view_subscribers', 'manage_subscribers']);
        try {
            $denied->export(new Request());
            self::fail('Refused.');
        } catch (\Symfony\Component\Security\Core\Exception\AccessDeniedException) {
        }

        $controller = $this->controller(['view_subscribers', 'export_subscribers']);
        $this->store->add((new Subscriber())->setEmail('a@example.org')->setName('=cmd'));
        $response = $controller->export(new Request());

        self::assertInstanceOf(StreamedResponse::class, $response);
        self::assertStringContainsString('attachment; filename="subscribers-', (string) $response->headers->get('Content-Disposition'));
        ob_start();
        $response->sendContent();
        $csv = (string) ob_get_clean();
        self::assertStringStartsWith("email,name,list,status,subscribed_at,source\n", $csv);
        self::assertStringContainsString("'=cmd", $csv);
    }

    public function testAnImportIsAPreviewUnlessItIsToldNotToBe(): void
    {
        $controller = $this->controller(['manage_subscribers']);
        $this->lists->ensure('fr', 'FR');
        $csv = "email,name\nada@example.org,Ada\nbad,Bad\n";

        $preview = self::data($controller->import(self::json(['csv' => $csv, 'list' => 'fr'])));
        self::assertFalse($preview['written']);
        self::assertSame(1, $preview['new']);
        self::assertSame(1, \count($preview['invalid']));
        self::assertNull($this->store->byEmail('ada@example.org', 'fr'));

        $done = self::data($controller->import(self::json(['csv' => $csv, 'list' => 'fr', 'preview' => false, 'attested' => true])));
        self::assertTrue($done['written']);
        self::assertSame(1, $done['created']);
        self::assertTrue($this->store->byEmail('ada@example.org', 'fr')?->isConfirmed());

        self::assertSame(404, $controller->import(self::json(['csv' => $csv, 'list' => 'nope']))->getStatusCode());
    }

    public function testABodyThatIsNotJsonIsRefused(): void
    {
        $controller = $this->controller(['manage_subscribers']);

        self::assertSame(422, $controller->createList(new Request([], [], [], [], [], [], 'not json'))->getStatusCode());
    }

    public function testTheDataOfAPersonIsAFileThatNeedsTheExportPolicy(): void
    {
        $denied = $this->controller(['view_subscribers', 'manage_subscribers']);
        $subscriber = (new Subscriber())->setEmail('ada@example.org');
        $this->store->add($subscriber);
        $id = (int) $subscriber->getId();

        try {
            $denied->data($id);
            self::fail('Refused.');
        } catch (\Symfony\Component\Security\Core\Exception\AccessDeniedException) {
        }

        $controller = $this->controller(['view_subscribers', 'export_subscribers']);
        $subscriber = (new Subscriber())->setEmail('ada@example.org');
        $this->store->add($subscriber);
        $response = $controller->data((int) $subscriber->getId());

        self::assertStringContainsString('attachment; filename="subscriber-', (string) $response->headers->get('Content-Disposition'));
        self::assertSame('ada@example.org', self::data($response)['subscriber']['email']);
        self::assertSame(404, $controller->data(9999)->getStatusCode());
    }

    public function testHowAListGrowsIsAskedByDaysAndAnUnknownListIs404(): void
    {
        $controller = $this->controller(['view_subscribers']);
        $this->lists->ensure('fr', 'FR');
        $this->store->add((new Subscriber())->setEmail('a@example.org')->setListId('fr')->setConfirmed(true));

        $data = self::data($controller->listStats(new Request(['days' => '7']), 'fr'));

        self::assertSame(7, $data['days']);
        self::assertCount(7, $data['series']);
        self::assertSame(1, $data['subscribed']);
        self::assertSame(404, $controller->listStats(new Request(), 'nope')->getStatusCode());
    }

    public function testTheSitesOfAListAreGivenByTheApiAndTheCatalogComesWithTheLists(): void
    {
        $controller = $this->controller(['view_subscribers', 'manage_subscribers']);
        $this->lists->ensure('fr', 'FR');

        $catalog = self::data($controller->lists())['sites'];
        self::assertSame([['site' => 'site', 'name' => 'site', 'siteaccesses' => ['site']], ['site' => 'site_fr', 'name' => 'site_fr', 'siteaccesses' => ['site_fr']]], $catalog);

        $done = $controller->linkSites(self::json(['siteaccesses' => ['site', 'site_fr']]), 'fr');
        self::assertSame(200, $done->getStatusCode());
        self::assertSame(['identifier' => 'fr', 'siteaccesses' => ['site', 'site_fr']], self::data($done));
        self::assertSame(422, $controller->linkSites(self::json(['siteaccesses' => ['admin']]), 'fr')->getStatusCode());
        self::assertSame(422, $controller->linkSites(self::json([]), 'fr')->getStatusCode());
        self::assertSame(404, $controller->linkSites(self::json(['siteaccesses' => []]), 'nope')->getStatusCode());
    }

    public function testLinkingNeedsThePolicyManage(): void
    {
        $this->expectException(\Symfony\Component\Security\Core\Exception\AccessDeniedException::class);
        $this->controller(['view_subscribers'])->linkSites(self::json(['siteaccesses' => []]), 'fr');
    }

    public function testTheSubscribersAreFilteredBySiteThroughItsLists(): void
    {
        $controller = $this->controller(['view_subscribers']);
        $this->store->add((new Subscriber())->setEmail('fr@example.org')->setListId('fr')->setConfirmed(true));
        $this->store->add((new Subscriber())->setEmail('other@example.org')->setListId('other')->setConfirmed(true));

        $all = self::data($controller->search(new Request()));
        $site = self::data($controller->search(new Request(['site' => 'site'])));
        $nobody = self::data($controller->search(new Request(['site' => 'no_such_site'])));

        self::assertSame(2, $all['total']);
        self::assertSame(['fr@example.org'], array_column($site['items'], 'email'));
        self::assertSame(0, $nobody['total'], 'a site that is not known has no list');
    }
}
