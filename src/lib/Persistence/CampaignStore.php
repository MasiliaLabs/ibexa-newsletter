<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Persistence;

use DateTimeImmutable;
use Masilia\IbexaNewsletter\Campaign\CampaignStatus;
use Masilia\IbexaNewsletter\Persistence\Entity\Campaign;

/**
 * Where the campaigns are kept.
 *
 * @internal
 */
interface CampaignStore
{
    public function find(int $id): ?Campaign;

    /** @return list<Campaign> The latest first */
    public function all(?CampaignStatus $status = null): array;

    /** @return list<Campaign> The scheduled ones whose date has come, the oldest date first */
    public function due(DateTimeImmutable $now): array;

    public function add(Campaign $campaign): void;

    /** Keeps the changes made to campaigns that were read from the store. */
    public function save(): void;

    public function remove(Campaign $campaign): void;
}
