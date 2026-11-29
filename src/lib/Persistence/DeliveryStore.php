<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Persistence;

use Masilia\IbexaNewsletter\Persistence\Entity\Delivery;

/**
 * Where the mails of the campaigns, person by person, are kept.
 *
 * @internal
 */
interface DeliveryStore
{
    /**
     * A line for each confirmed subscriber of the list that has none yet for this campaign. Safe to call again (a line is never made
     * twice for the same person), which is what lets a campaign start again after a crash.
     *
     * @return int How many lines were made
     */
    public function prepare(int $campaignId, string $listId): int;

    /** @return list<Delivery> Lines that wait, by number, at most $limit of them, after the number $afterId */
    public function pending(int $campaignId, int $limit, int $afterId = 0): array;

    /**
     * One worker takes the line to write the mail: only the first to ask gets it, so a mail is never written twice, even when the same
     * batch is handled twice. A line that stays "sending" (the worker died) is taken up again by retry(), by someone who looks.
     */
    public function claim(Delivery $delivery): bool;

    /**
     * The lines that failed with fewer than $maxAttempts tries, and the ones left "sending", wait again.
     *
     * @return int How many
     */
    public function retry(int $campaignId, int $maxAttempts): int;

    /** @return list<Delivery> The lines that failed (to try again, or to show) */
    public function failed(int $campaignId, int $limit = 100): array;

    /** @return array<string, int> How many lines of the campaign are in each status (every status has a key) */
    public function counts(int $campaignId): array;

    public function find(int $campaignId, int $subscriberId): ?Delivery;

    /** Keeps the changes made to lines that were read from the store. */
    public function save(): void;

    /** The lines of a person, in every campaign: they go with the person. @return int How many */
    public function eraseForSubscriber(int $subscriberId): int;

    /** The latest campaign whose mail went out to the person (what a bounce is about), or null. */
    public function latestCampaignFor(int $subscriberId): ?int;

    /** The lines of a person that wait are skipped (the address was refused). @return int How many */
    public function skipPendingFor(int $subscriberId, string $reason): int;

    /** The lines of a campaign that is deleted. */
    public function eraseForCampaign(int $campaignId): int;

    /** Lines that wait go to "skipped": the campaign was cancelled. @return int How many */
    public function skipPending(int $campaignId, string $reason): int;
}
