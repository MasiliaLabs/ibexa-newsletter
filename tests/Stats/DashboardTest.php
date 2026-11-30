<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Tests\Stats;

use DateTimeImmutable;
use Masilia\IbexaNewsletter\Admin\AdminError;
use Masilia\IbexaNewsletter\Persistence\DoctrineCampaignStore;
use Masilia\IbexaNewsletter\Persistence\DoctrineDeliveryStore;
use Masilia\IbexaNewsletter\Persistence\DoctrineEventStore;
use Masilia\IbexaNewsletter\Persistence\DoctrineListStore;
use Masilia\IbexaNewsletter\Persistence\DoctrineSubscriberDirectory;
use Masilia\IbexaNewsletter\Persistence\Entity\Campaign;
use Masilia\IbexaNewsletter\Persistence\Entity\Subscriber;
use Masilia\IbexaNewsletter\Stats\Dashboard;
use Masilia\IbexaNewsletter\Tests\Support\FakeAccess;
use Masilia\IbexaNewsletter\Tests\Support\TestDatabase;
use Masilia\IbexaNewsletter\Tracking\EventType;
use PHPUnit\Framework\TestCase;

final class DashboardTest extends TestCase
{
    private Dashboard $dashboard;

    private DoctrineEventStore $events;

    private DoctrineDeliveryStore $deliveries;

    private DoctrineCampaignStore $campaigns;

    private DoctrineListStore $lists;

    private \Doctrine\ORM\EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->em = TestDatabase::entityManager();
        $this->events = new DoctrineEventStore($this->em);
        $this->deliveries = new DoctrineDeliveryStore($this->em);
        $this->campaigns = new DoctrineCampaignStore($this->em);
        $this->lists = new DoctrineListStore($this->em);
        $this->dashboard = new Dashboard($this->campaigns, $this->deliveries, $this->events, new DoctrineSubscriberDirectory($this->em), $this->lists, new FakeAccess());
    }

    public function testACampaignsNumbersAndRatesAreOfTheMailsSent(): void
    {
        $campaign = (new Campaign('May', 'S', 'fr', 'site'))->edit('May', 'S', null, 'fr', 'site', Campaign::DEFAULT_TEMPLATE, null, [], true);
        $this->campaigns->add($campaign);
        $id = (int) $campaign->getId();
        for ($i = 1; $i <= 10; ++$i) {
            $s = (new Subscriber())->setEmail("p$i@x.test")->setListId('fr')->setConfirmed(true);
            $this->em->persist($s);
        }
        $this->em->flush();
        $this->deliveries->prepare($id, 'fr');
        foreach ($this->deliveries->pending($id, 20) as $n => $line) {
            $n < 8 ? $line->markSent() : $line->markFailed('refused');
        }
        $this->deliveries->save();
        foreach ([1, 1, 2, 3] as $who) {
            $this->events->record(EventType::Open, $id, $who);
        }
        $this->events->record(EventType::Click, $id, 1, 'https://x.test/a');
        $this->events->record(EventType::Click, $id, 1, 'https://x.test/a');
        $this->events->record(EventType::HardBounce, $id, 4);
        $this->events->record(EventType::SoftBounce, $id, 5);
        $this->events->record(EventType::Unsubscribe, $id, 6);
        $this->events->record(EventType::Complaint, $id, 7);

        $c = $this->dashboard->campaign($id);

        self::assertSame(['sent' => 8, 'failed' => 2, 'pending' => 0, 'skipped' => 0], $c['mails']);
        self::assertSame([4, 3], [$c['opens']['total'], $c['opens']['people']]);
        self::assertSame([2, 1], [$c['clicks']['total'], $c['clicks']['people']]);
        self::assertSame(['hard' => 1, 'soft' => 1], $c['bounced']);
        self::assertSame([1, 1], [$c['unsubscribed'], $c['complaints']]);
        self::assertSame(['open' => 37.5, 'click' => 12.5, 'bounce' => 25.0, 'unsubscribe' => 12.5, 'complaint' => 12.5], $c['rates']);
        self::assertSame([['url' => 'https://x.test/a', 'clicks' => 2, 'people' => 1]], $c['links']);
        self::assertTrue($c['measured']);
    }

    public function testACampaignNobodyGotHasNoRatesAndNoDivisionByZero(): void
    {
        $campaign = new Campaign('May', 'S', 'fr', 'site');
        $this->campaigns->add($campaign);

        $c = $this->dashboard->campaign((int) $campaign->getId());

        self::assertSame(['open' => 0.0, 'click' => 0.0, 'bounce' => 0.0, 'unsubscribe' => 0.0, 'complaint' => 0.0], $c['rates']);
        self::assertFalse($c['measured']);
        $this->expectException(AdminError::class);
        $this->dashboard->campaign(999);
    }

    public function testTheRowsOfTheCsvNameEachMetricAndLink(): void
    {
        $campaign = new Campaign('May', 'S', 'fr', 'site');
        $this->campaigns->add($campaign);
        $this->events->record(EventType::Click, (int) $campaign->getId(), 1, 'https://x.test/a');

        $rows = $this->dashboard->campaignRows((int) $campaign->getId());

        self::assertSame(['campaign', 'May'], $rows[0]);
        self::assertContains(['clicks_total', 1], $rows);
        self::assertSame(['link: https://x.test/a', '1 clicks, 1 people'], end($rows));
    }

    public function testAListsGrowthIsDayByDayWithZeroDaysAndTheCurrentCounts(): void
    {
        $this->lists->ensure('fr', 'FR');
        $now = new DateTimeImmutable('2026-12-10 15:00');
        $make = function (string $email, string $created, ?string $left = null): void {
            $s = (new Subscriber())->setEmail($email)->setListId('fr')->setConfirmed(true);
            $this->em->persist($s);
            $this->em->flush();
            $meta = $this->em->getClassMetadata(Subscriber::class);
            $this->em->getConnection()->executeStatement(sprintf('UPDATE masilia_newsletter_subscriber SET %s = ?, %s = ?, %s = ? WHERE id = ?', $meta->getColumnName('createdAt'), $meta->getColumnName('unsubscribedAt'), $meta->getColumnName('isActive')), [$created, $left, $left === null ? 1 : 0, $s->getId()]);
        };
        $make('a@x.test', '2026-12-10 09:00:00');
        $make('b@x.test', '2026-12-10 11:00:00');
        $make('c@x.test', '2026-12-08 11:00:00', '2026-12-09 10:00:00');
        $make('old@x.test', '2026-01-01 11:00:00');
        $this->em->clear();

        $g = $this->dashboard->list('fr', 3, $now);

        self::assertSame([['day' => '2026-12-08', 'subscribed' => 1, 'unsubscribed' => 0], ['day' => '2026-12-09', 'subscribed' => 0, 'unsubscribed' => 1], ['day' => '2026-12-10', 'subscribed' => 2, 'unsubscribed' => 0]], $g['series']);
        self::assertSame([3, 1, 3], [$g['subscribed'], $g['unsubscribed'], $g['days']]);
        self::assertSame(4, $g['current']['total']);
        self::assertCount(365, $this->dashboard->list('fr', 9999, $now)['series'], 'the window is capped');
        $this->expectException(AdminError::class);
        $this->dashboard->list('nope');
    }
}
