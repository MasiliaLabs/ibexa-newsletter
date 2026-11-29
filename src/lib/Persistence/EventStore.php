<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Persistence;

use DateTimeImmutable;
use Masilia\IbexaNewsletter\Tracking\EventType;

/**
 * Where the events of the campaigns are kept.
 *
 * @internal
 */
interface EventStore
{
    public function record(EventType $type, ?int $campaignId, ?int $subscriberId, ?string $url = null, ?DateTimeImmutable $at = null): void;

    /** @return array<string, array{total: int, unique: int}> By type (every type has a key): how many times, and by how many different people */
    public function counts(int $campaignId): array;

    /** @return list<array{url: string, clicks: int, people: int}> The links that were followed, the most followed first */
    public function topLinks(int $campaignId, int $limit = 10): array;

    /** How many times mails to the person bounced for now, since a date. */
    public function softBounces(int $subscriberId, DateTimeImmutable $since): int;

    /** The lines of a person: they go with the person. @return int How many */
    public function eraseForSubscriber(int $subscriberId): int;

    public function eraseForCampaign(int $campaignId): int;
}
