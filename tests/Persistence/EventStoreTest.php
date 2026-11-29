<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Tests\Persistence;

use DateTimeImmutable;
use Masilia\IbexaNewsletter\Persistence\DoctrineEventStore;
use Masilia\IbexaNewsletter\Tests\Support\TestDatabase;
use Masilia\IbexaNewsletter\Tracking\EventType;
use PHPUnit\Framework\TestCase;

final class EventStoreTest extends TestCase
{
    private DoctrineEventStore $events;

    protected function setUp(): void
    {
        $this->events = new DoctrineEventStore(TestDatabase::entityManager());
    }

    public function testTheCountsSayHowManyTimesAndByHowManyPeople(): void
    {
        $this->events->record(EventType::Open, 1, 10);
        $this->events->record(EventType::Open, 1, 10);
        $this->events->record(EventType::Open, 1, 11);
        $this->events->record(EventType::Open, 2, 12);
        $this->events->record(EventType::Unsubscribe, 1, 10);

        $counts = $this->events->counts(1);

        self::assertSame(['total' => 3, 'unique' => 2], $counts['open']);
        self::assertSame(['total' => 1, 'unique' => 1], $counts['unsubscribe']);
        self::assertSame(['total' => 0, 'unique' => 0], $counts['complaint'], 'every type has a key');
        self::assertCount(6, $counts);
    }

    public function testTheMostFollowedLinksComeFirst(): void
    {
        foreach ([['a', 10], ['a', 11], ['b', 10], ['a', 10]] as [$url, $who]) {
            $this->events->record(EventType::Click, 1, $who, 'https://x.test/'.$url);
        }
        $this->events->record(EventType::Click, 2, 10, 'https://x.test/other');

        self::assertSame([
            ['url' => 'https://x.test/a', 'clicks' => 3, 'people' => 2],
            ['url' => 'https://x.test/b', 'clicks' => 1, 'people' => 1],
        ], $this->events->topLinks(1));
        self::assertCount(1, $this->events->topLinks(1, 1));
    }

    public function testSoftBouncesAreCountedSinceADate(): void
    {
        $this->events->record(EventType::SoftBounce, 1, 5, null, new DateTimeImmutable('-40 days'));
        $this->events->record(EventType::SoftBounce, 1, 5, null, new DateTimeImmutable('-2 days'));
        $this->events->record(EventType::HardBounce, 1, 5);

        self::assertSame(1, $this->events->softBounces(5, new DateTimeImmutable('-30 days')));
        self::assertSame(2, $this->events->softBounces(5, new DateTimeImmutable('-60 days')));
        self::assertSame(0, $this->events->softBounces(6, new DateTimeImmutable('-60 days')));
    }

    public function testAPersonsEventsGoWithThemAndACampaignsWithIt(): void
    {
        $this->events->record(EventType::Open, 1, 10);
        $this->events->record(EventType::Open, 2, 10);
        $this->events->record(EventType::Open, 1, 11);

        self::assertSame(2, $this->events->eraseForSubscriber(10));
        self::assertSame(1, $this->events->counts(1)['open']['total']);
        self::assertSame(1, $this->events->eraseForCampaign(1));
        self::assertSame(0, $this->events->counts(1)['open']['total']);
    }
}
