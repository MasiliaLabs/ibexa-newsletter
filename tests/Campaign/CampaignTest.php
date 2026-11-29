<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Tests\Campaign;

use DateTimeImmutable;
use Masilia\IbexaNewsletter\Campaign\CampaignStatus;
use Masilia\IbexaNewsletter\Campaign\InvalidCampaignChange;
use Masilia\IbexaNewsletter\Persistence\Entity\Campaign;
use PHPUnit\Framework\TestCase;

final class CampaignTest extends TestCase
{
    private function campaign(): Campaign
    {
        return new Campaign('May', 'News of May', 'fr', 'site');
    }

    public function testItStartsAsADraftWithTheDefaultTemplate(): void
    {
        $campaign = $this->campaign();

        self::assertSame(CampaignStatus::Draft, $campaign->getStatus());
        self::assertSame(Campaign::DEFAULT_TEMPLATE, $campaign->getTemplate());
        self::assertSame([], $campaign->getContentIds());
    }

    public function testEditingKeepsTheContentsInOrderOnceEach(): void
    {
        $campaign = $this->campaign()->edit('May', 'Subject', 'Pre', 'en', 'site_en', 'x.twig', 'Hello', [5, 3, 5, 9, 3]);

        self::assertSame([5, 3, 9], $campaign->getContentIds());
        self::assertSame(['en', 'site_en', 'x.twig'], [$campaign->getListId(), $campaign->getSiteaccess(), $campaign->getTemplate()]);
    }

    public function testTheLifeOfACampaign(): void
    {
        $campaign = $this->campaign();
        $date = new DateTimeImmutable('2030-01-01 10:00');

        $campaign->schedule($date);
        self::assertSame([CampaignStatus::Scheduled, $date], [$campaign->getStatus(), $campaign->getScheduledAt()]);
        self::assertTrue($campaign->getStatus()->isEditable());

        $campaign->unschedule();
        self::assertSame([CampaignStatus::Draft, null], [$campaign->getStatus(), $campaign->getScheduledAt()]);

        $campaign->start();
        self::assertSame(CampaignStatus::Sending, $campaign->getStatus());
        self::assertNotNull($campaign->getStartedAt());
        self::assertFalse($campaign->getStatus()->isEditable());

        $campaign->finish();
        self::assertSame(CampaignStatus::Sent, $campaign->getStatus());
        self::assertTrue($campaign->getStatus()->isFinal());
    }

    /** @return iterable<string, array{callable(Campaign): mixed}> */
    public static function refused(): iterable
    {
        yield 'edit a campaign that is going out' => [static fn (Campaign $c) => $c->start()->edit('a', 'b', null, 'fr', 's', 't', null, [])];
        yield 'schedule a campaign that is going out' => [static fn (Campaign $c) => $c->start()->schedule(new DateTimeImmutable())];
        yield 'start a campaign twice' => [static fn (Campaign $c) => $c->start()->start()];
        yield 'finish a draft' => [static fn (Campaign $c) => $c->finish()];
        yield 'unschedule a draft' => [static fn (Campaign $c) => $c->unschedule()];
        yield 'cancel a campaign that is sent' => [static fn (Campaign $c) => $c->start()->finish()->cancel()];
        yield 'start a cancelled campaign' => [static fn (Campaign $c) => $c->cancel()->start()];
    }

    /** @param callable(Campaign): mixed $change */
    #[\PHPUnit\Framework\Attributes\DataProvider('refused')]
    public function testAChangeThatTheStateDoesNotAllowIsRefused(callable $change): void
    {
        $this->expectException(InvalidCampaignChange::class);
        $change($this->campaign());
    }

    public function testACampaignThatIsGoingOutCanBeCancelledAndKeepsWhenItStopped(): void
    {
        $campaign = $this->campaign()->start();
        $campaign->cancel(new DateTimeImmutable('2030-02-02'));

        self::assertSame(CampaignStatus::Cancelled, $campaign->getStatus());
        self::assertSame('2030-02-02', $campaign->getFinishedAt()?->format('Y-m-d'));
    }
}
