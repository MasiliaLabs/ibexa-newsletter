<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Stats;

use DateTimeImmutable;
use Masilia\IbexaNewsletter\Admin\AdminError;
use Masilia\IbexaNewsletter\Persistence\CampaignStore;
use Masilia\IbexaNewsletter\Persistence\DeliveryStore;
use Masilia\IbexaNewsletter\Persistence\EventStore;
use Masilia\IbexaNewsletter\Persistence\ListStore;
use Masilia\IbexaNewsletter\Persistence\SubscriberDirectory;
use Masilia\IbexaNewsletter\Security\NewsletterAccess;
use Masilia\IbexaNewsletter\Tracking\EventType;

/**
 * The numbers: what became of the mails of a campaign (sent, failed, bounced, complained, left, and, when it was measured, opened and
 * followed), and how a list grows (who subscribed and who left, day by day). Rates are of the mails sent.
 *
 * @internal
 */
final readonly class Dashboard
{
    public const int MAX_DAYS = 365;

    public function __construct(
        private CampaignStore $campaigns,
        private DeliveryStore $deliveries,
        private EventStore $events,
        private SubscriberDirectory $directory,
        private ListStore $lists,
        private NewsletterAccess $access,
    ) {
    }

    /**
     * @return array{
     *     campaign: int, name: string, measured: bool,
     *     mails: array{sent: int, failed: int, pending: int, skipped: int},
     *     bounced: array{hard: int, soft: int}, complaints: int, unsubscribed: int,
     *     opens: array{total: int, people: int}, clicks: array{total: int, people: int},
     *     rates: array{open: float, click: float, bounce: float, unsubscribe: float, complaint: float},
     *     links: list<array{url: string, clicks: int, people: int}>
     * }
     */
    public function campaign(int $id): array
    {
        $campaign = $this->campaigns->find($id) ?? throw AdminError::notFound(sprintf('There is no campaign %d.', $id));
        if (!$this->access->canSiteAccess($campaign->getSiteaccess(), 'send')) {
            throw AdminError::forbidden(sprintf('Your role does not cover the site "%s" for this.', $campaign->getSiteaccess()));
        }
        $mails = $this->deliveries->counts($id);
        $events = $this->events->counts($id);
        $sent = $mails['sent'];
        $hard = $events[EventType::HardBounce->value]['unique'];
        $soft = $events[EventType::SoftBounce->value]['unique'];
        $complaints = $events[EventType::Complaint->value]['unique'];
        $left = $events[EventType::Unsubscribe->value]['unique'];
        $opens = $events[EventType::Open->value];
        $clicks = $events[EventType::Click->value];
        $rate = static fn (int $n): float => $sent === 0 ? 0.0 : round($n * 100 / $sent, 1);

        return [
            'campaign' => $id,
            'name' => $campaign->getName(),
            'measured' => $campaign->isTracking(),
            'mails' => ['sent' => $sent, 'failed' => $mails['failed'], 'pending' => $mails['pending'] + $mails['sending'], 'skipped' => $mails['skipped']],
            'bounced' => ['hard' => $hard, 'soft' => $soft],
            'complaints' => $complaints,
            'unsubscribed' => $left,
            'opens' => ['total' => $opens['total'], 'people' => $opens['unique']],
            'clicks' => ['total' => $clicks['total'], 'people' => $clicks['unique']],
            'rates' => ['open' => $rate($opens['unique']), 'click' => $rate($clicks['unique']), 'bounce' => $rate($hard + $soft), 'unsubscribe' => $rate($left), 'complaint' => $rate($complaints)],
            'links' => $this->events->topLinks($id),
        ];
    }

    /**
     * How a list grows over the last days: for each day, who subscribed and who left (days with nobody are there, with zeros).
     *
     * @return array{list: string, name: string, days: int, subscribed: int, unsubscribed: int, current: array<string, int>, series: list<array{day: string, subscribed: int, unsubscribed: int}>}
     */
    public function list(string $identifier, int $days = 30, ?DateTimeImmutable $now = null): array
    {
        $list = $this->lists->byIdentifier($identifier) ?? throw AdminError::notFound(sprintf('There is no list "%s".', $identifier));
        if (!$this->access->canList($identifier, 'view_subscribers')) {
            throw AdminError::forbidden(sprintf('Your role does not cover the list "%s" for this.', $identifier));
        }
        $days = max(1, min(self::MAX_DAYS, $days));
        $today = ($now ?? new DateTimeImmutable())->setTime(0, 0);
        $since = $today->modify(sprintf('-%d days', $days - 1));

        $series = [];
        for ($i = 0; $i < $days; ++$i) {
            $series[$since->modify(sprintf('+%d days', $i))->format('Y-m-d')] = ['day' => $since->modify(sprintf('+%d days', $i))->format('Y-m-d'), 'subscribed' => 0, 'unsubscribed' => 0];
        }
        foreach (['subscribed', 'unsubscribed'] as $what) {
            foreach ($this->directory->momentsSince($identifier, $what, $since) as $moment) {
                $day = $moment->format('Y-m-d');
                if (isset($series[$day])) {
                    ++$series[$day][$what];
                }
            }
        }

        return [
            'list' => $identifier,
            'name' => $list->getName(),
            'days' => $days,
            'subscribed' => array_sum(array_column($series, 'subscribed')),
            'unsubscribed' => array_sum(array_column($series, 'unsubscribed')),
            'current' => $this->directory->counts()[$identifier] ?? ['total' => 0, 'pending' => 0, 'confirmed' => 0, 'unsubscribed' => 0, 'rejected' => 0],
            'series' => array_values($series),
        ];
    }

    /**
     * The numbers of a campaign as the lines of a CSV (a metric and its value), for a spreadsheet.
     *
     * @return list<array{string, string|int|float}>
     */
    public function campaignRows(int $id): array
    {
        $c = $this->campaign($id);
        $rows = [
            ['campaign', $c['name']],
            ['mails_sent', $c['mails']['sent']], ['mails_failed', $c['mails']['failed']], ['mails_waiting', $c['mails']['pending']], ['mails_skipped', $c['mails']['skipped']],
            ['bounced_hard', $c['bounced']['hard']], ['bounced_soft', $c['bounced']['soft']], ['complaints', $c['complaints']], ['unsubscribed', $c['unsubscribed']],
            ['measured', $c['measured'] ? 'yes' : 'no'],
            ['opens_total', $c['opens']['total']], ['opens_people', $c['opens']['people']], ['clicks_total', $c['clicks']['total']], ['clicks_people', $c['clicks']['people']],
            ['open_rate_percent', $c['rates']['open']], ['click_rate_percent', $c['rates']['click']], ['bounce_rate_percent', $c['rates']['bounce']], ['unsubscribe_rate_percent', $c['rates']['unsubscribe']], ['complaint_rate_percent', $c['rates']['complaint']],
        ];
        foreach ($c['links'] as $link) {
            $rows[] = ['link: '.$link['url'], $link['clicks'].' clicks, '.$link['people'].' people'];
        }

        return $rows;
    }
}
