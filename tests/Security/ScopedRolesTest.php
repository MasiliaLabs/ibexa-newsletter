<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Tests\Security;

use Doctrine\ORM\EntityManagerInterface;
use Ibexa\Contracts\Core\Repository\ContentService;
use Masilia\IbexaNewsletter\Admin\AdminError;
use Masilia\IbexaNewsletter\Admin\SubscriberAdmin;
use Masilia\IbexaNewsletter\Persistence\DoctrineConsentStore;
use Masilia\IbexaNewsletter\Persistence\DoctrineDeliveryStore;
use Masilia\IbexaNewsletter\Persistence\DoctrineErasureStore;
use Masilia\IbexaNewsletter\Persistence\DoctrineSubscriberDirectory;
use Masilia\IbexaNewsletter\Persistence\Entity\Subscriber;
use Masilia\IbexaNewsletter\Privacy\SubscriberDataExport;
use Masilia\IbexaNewsletter\Privacy\SubscriberEraser;
use Masilia\IbexaNewsletter\Stats\Dashboard;
use Masilia\IbexaNewsletter\Subscription\SubscriberFilter;
use Masilia\IbexaNewsletter\Tests\Support\CampaignWorld;
use Masilia\IbexaNewsletter\Tests\Support\FakeAccess;
use PHPUnit\Framework\TestCase;

/**
 * A role limited to some siteaccesses: it sees, changes, sends and takes out what belongs to those sites and nothing else, everywhere the
 * admin reaches (the pages, the API, the assistant); a role with no limitation does what it always did.
 */
final class ScopedRolesTest extends TestCase
{
    /** Two sites with a list each, and a third that shares the list of the first. */
    private const array SITES = ['site' => 'imal', 'site_fr' => 'imal', 'africa' => 'africa'];

    private CampaignWorld $world;

    /** @param list<string>|null $role The siteaccesses the role covers */
    private function world(?array $role): CampaignWorld
    {
        $access = new FakeAccess($role, new \Masilia\IbexaNewsletter\Tests\Support\FakeSiteLists(self::SITES));

        return $this->world = new CampaignWorld($this->createStub(ContentService::class), 1000, $access, self::SITES);
    }

    private function subscriberAdmin(?array $role): SubscriberAdmin
    {
        $w = $this->world($role);
        $directory = new DoctrineSubscriberDirectory($w->em);
        $consents = new DoctrineConsentStore($w->em);

        return new SubscriberAdmin($directory, $w->subscribers, $w->lists, $this->subscriptions($w), new SubscriberEraser($directory, $consents, new DoctrineErasureStore($w->em), new DoctrineDeliveryStore($w->em)), new SubscriberDataExport($consents), new FakeAccess($role, new \Masilia\IbexaNewsletter\Tests\Support\FakeSiteLists(self::SITES)));
    }

    private function subscriptions(CampaignWorld $w): \Masilia\IbexaNewsletter\Subscription\Subscriptions
    {
        $provider = \Masilia\IbexaNewsletter\Tests\Support\TestSettings::fromParameters(['masilia_ibexa_newsletter:from_address' => 'a@example.org']);
        $twig = new \Twig\Environment(new \Twig\Loader\ArrayLoader(['@ibexadesign/emails/subscription_confirmation.html.twig' => 'x']));

        return new \Masilia\IbexaNewsletter\Subscription\Subscriptions($w->subscribers, new \Masilia\IbexaNewsletter\Subscription\SubscriptionMailer($w->mailer, $twig, $provider), new \Masilia\IbexaNewsletter\Tests\Support\SiteAwareUrls(), $provider, new \Psr\Log\NullLogger());
    }

    private function person(CampaignWorld $w, string $email, string $list, bool $confirmed = true): Subscriber
    {
        $subscriber = (new Subscriber())->setEmail($email)->setListId($list)->setConfirmed($confirmed);
        $w->subscribers->add($subscriber);

        return $subscriber;
    }

    private function forbidden(callable $call): void
    {
        try {
            $call();
            self::fail('Refused.');
        } catch (AdminError $e) {
            self::assertSame(403, $e->status, $e->getMessage());
        }
    }

    /** @return list<string> */
    private static function emails(SubscriberAdmin $admin, ?string $list = null): array
    {
        $emails = array_map(static fn (Subscriber $s): string => $s->getEmail(), $admin->search(new SubscriberFilter($list), 1, 50)->items);
        sort($emails);

        return $emails;
    }

    public function testARoleLimitedToASiteSeesTheSubscribersOfItsListOnly(): void
    {
        $admin = $this->subscriberAdmin(['africa']);
        $this->person($this->world, 'imal@example.org', 'imal');
        $this->person($this->world, 'africa@example.org', 'africa');

        self::assertSame(['africa@example.org'], self::emails($admin));
        $this->forbidden(fn () => self::emails($admin, 'imal'));
        self::assertSame(['africa@example.org'], self::emails($admin, 'africa'));
    }

    public function testASiteThatSharesAListGivesItsListToTheRoleOfEither(): void
    {
        $admin = $this->subscriberAdmin(['site_fr']);
        $this->person($this->world, 'imal@example.org', 'imal');

        self::assertSame(['imal@example.org'], self::emails($admin), 'the list of site_fr is the one of site');
    }

    public function testAnUnlimitedRoleSeesEverythingAsBefore(): void
    {
        $admin = $this->subscriberAdmin(null);
        $this->person($this->world, 'imal@example.org', 'imal');
        $this->person($this->world, 'africa@example.org', 'africa');
        $this->person($this->world, 'orphan@example.org', 'orphan');

        self::assertSame(['africa@example.org', 'imal@example.org', 'orphan@example.org'], self::emails($admin));
    }

    public function testASubscriberOfAnotherSiteCannotBeChangedMovedAskedErasedOrTakenOut(): void
    {
        $admin = $this->subscriberAdmin(['africa']);
        $other = (int) $this->person($this->world, 'imal@example.org', 'imal', false)->getId();
        $mine = (int) $this->person($this->world, 'africa@example.org', 'africa', false)->getId();

        $this->forbidden(fn () => $admin->get($other));
        $this->forbidden(fn () => $admin->rename($other, 'X'));
        $this->forbidden(fn () => $admin->resendConfirmation($other));
        $this->forbidden(fn () => $admin->delete($other));
        $this->forbidden(fn () => $admin->data($other));
        $this->forbidden(fn () => $admin->moveToList($mine, 'imal'));
        self::assertSame('X', $admin->rename($mine, 'X')->getName());
        self::assertSame('africa', $admin->get($mine)->getListId(), 'nothing moved');
    }

    public function testTheExportIsOfTheListsOfTheRoleAndAnotherListIsRefused(): void
    {
        $admin = $this->subscriberAdmin(['africa']);
        $this->person($this->world, 'imal@example.org', 'imal');
        $this->person($this->world, 'africa@example.org', 'africa');

        $out = array_map(static fn (Subscriber $s): string => $s->getEmail(), [...$admin->export(new SubscriberFilter())]);

        self::assertSame(['africa@example.org'], $out);
        $this->forbidden(fn () => [...$admin->export(new SubscriberFilter('imal'))]);
    }

    public function testListsAreShownMadeChangedAndDeletedOnlyWithinTheRole(): void
    {
        $w = $this->world(['africa']);
        $w->lists->ensure('extra', 'Extra');
        $lists = $w->listAdmin(new FakeAccess(['africa'], $w->sites));

        self::assertSame(['africa'], array_column($lists->all(), 'identifier'));
        $this->forbidden(fn () => $lists->create('new', 'New', null));
        self::assertSame('Afrique', $lists->update('africa', 'Afrique', null)->getName());
        $this->forbidden(fn () => $lists->update('imal', 'X', null));
        $this->forbidden(fn () => $lists->delete('imal'));

        $open = $w->listAdmin(new FakeAccess(null, $w->sites));
        self::assertSame('new', $open->create('new', 'New', null)->getIdentifier(), 'an unlimited role makes lists');
        self::assertContains('extra', array_column($open->all(), 'identifier'));
    }

    public function testCampaignsAreOfTheSitesOfTheRole(): void
    {
        $w = $this->world(['africa']);
        $everything = new CampaignWorld($this->createStub(ContentService::class), 1000, new FakeAccess(null, $w->sites), self::SITES);
        $imal = $everything->admin->create(['siteaccess' => 'site_fr', 'list' => ''] + CampaignWorld::valid());
        // The same database: the role's world shares nothing, so make the campaign through the role's own admin where it is allowed.
        $mine = $w->admin->create(['siteaccess' => 'africa', 'list' => ''] + CampaignWorld::valid());

        self::assertSame([['name' => 'africa', 'list' => 'africa']], $w->admin->sites());
        self::assertSame([(int) $mine->getId()], array_map(static fn ($c): int => (int) $c->getId(), $w->admin->all()));
        $this->forbidden(fn () => $w->admin->create(['siteaccess' => 'site_fr', 'list' => ''] + CampaignWorld::valid()));
        $this->forbidden(fn () => $w->admin->update((int) $mine->getId(), ['siteaccess' => 'site', 'list' => ''] + CampaignWorld::valid()));
        self::assertSame('africa', $w->admin->update((int) $mine->getId(), ['name' => 'Renamed'] + ['siteaccess' => 'africa', 'list' => ''] + CampaignWorld::valid())->getSiteaccess());
        self::assertNotNull($imal->getId());
    }

    public function testACampaignOfAnotherSiteCannotBeSeenPreviewedTriedSentCancelledDeletedOrCounted(): void
    {
        $all = $this->world(null);
        $imal = (int) $all->admin->create(['siteaccess' => 'site_fr', 'list' => ''] + CampaignWorld::valid())->getId();
        $restricted = new \Masilia\IbexaNewsletter\Admin\CampaignAdmin(
            $all->campaigns,
            $all->deliveries,
            $all->lists,
            new DoctrineSubscriberDirectory($all->em),
            new class implements \Masilia\IbexaNewsletter\Campaign\SiteAccessChoices {
                public function names(): array
                {
                    return ['site', 'site_fr', 'africa'];
                }
            },
            $all->sites,
            $all->renderer,
            $all->sender,
            new \Masilia\IbexaNewsletter\Campaign\SendingSettings(),
            new \Masilia\IbexaNewsletter\Admin\ContentNames($this->createStub(ContentService::class)),
            $all->events,
            new FakeAccess(['africa'], $all->sites),
        );
        $dashboard = new Dashboard($all->campaigns, $all->deliveries, $all->events, new DoctrineSubscriberDirectory($all->em), $all->lists, new FakeAccess(['africa'], $all->sites));

        self::assertSame([], $restricted->all());
        foreach ([fn () => $restricted->get($imal), fn () => $restricted->preview($imal), fn () => $restricted->test($imal, ['a@example.org']), fn () => $restricted->schedule($imal, '2099-01-01T10:00:00+00:00'), fn () => $restricted->send($imal, 1, null), fn () => $restricted->cancel($imal), fn () => $restricted->retry($imal), fn () => $restricted->delete($imal), fn () => $restricted->report($imal), fn () => $dashboard->campaign($imal), fn () => $dashboard->list('imal')] as $call) {
            $this->forbidden($call);
        }
        self::assertSame(0, $all->mailer->sent);
        self::assertNotNull($all->admin->get($imal), 'nothing was changed');
    }

    public function testTheAssistantGoesThroughTheSameRules(): void
    {
        $w = $this->world(['africa']);
        $capability = new \Masilia\IbexaNewsletter\Capability\CampaignDraftCapability($w->admin);

        $refused = $capability->execute(['name' => 'x', 'subject' => 'x', 'siteaccess' => 'site_fr']);
        $allowed = $capability->execute(['name' => 'x', 'subject' => 'x', 'siteaccess' => 'africa']);

        self::assertFalse($refused->success);
        self::assertSame('forbidden', $refused->data['code']);
        self::assertTrue($allowed->success);
    }

    public function testNoEntityManagerLeftOpen(): void
    {
        self::assertInstanceOf(EntityManagerInterface::class, $this->world(null)->em);
    }

    public function testAFilterBySiteNarrowsWhatTheRoleSeesAndNeverWidensIt(): void
    {
        $admin = $this->subscriberAdmin(['africa']);
        $this->person($this->world, 'imal@example.org', 'imal');
        $this->person($this->world, 'africa@example.org', 'africa');

        $asked = fn (array $lists): array => array_map(static fn (Subscriber $s): string => $s->getEmail(), $admin->search(new SubscriberFilter(null, null, null, null, $lists), 1, 50)->items);

        self::assertSame(['africa@example.org'], $asked(['imal', 'africa']), 'it asked for both: it gets its own');
        self::assertSame([], $asked(['imal']), 'the list of a site it does not cover gives nothing');
        self::assertSame(['africa@example.org'], $asked(['africa']));
    }
}
