<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Persistence;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Masilia\IbexaNewsletter\Persistence\Entity\CampaignEvent;
use Masilia\IbexaNewsletter\Tracking\EventType;

/**
 * @internal
 */
final readonly class DoctrineEventStore implements EventStore
{
    public function __construct(private EntityManagerInterface $em)
    {
    }

    public function record(EventType $type, ?int $campaignId, ?int $subscriberId, ?string $url = null, ?DateTimeImmutable $at = null): void
    {
        $this->em->persist(new CampaignEvent($type, $campaignId, $subscriberId, $url, $at));
        $this->em->flush();
    }

    public function counts(int $campaignId): array
    {
        $counts = array_fill_keys(array_map(static fn (EventType $t): string => $t->value, EventType::cases()), ['total' => 0, 'unique' => 0]);
        $rows = $this->em->createQueryBuilder()->select('e.type AS type, COUNT(e.id) AS total, COUNT(DISTINCT e.subscriberId) AS people')
            ->from(CampaignEvent::class, 'e')->where('e.campaignId = :campaign')->setParameter('campaign', $campaignId)->groupBy('e.type')
            ->getQuery()->getArrayResult();
        foreach ($rows as $row) {
            $counts[(string) $row['type']] = ['total' => (int) $row['total'], 'unique' => (int) $row['people']];
        }

        return $counts;
    }

    public function topLinks(int $campaignId, int $limit = 10): array
    {
        $rows = $this->em->createQueryBuilder()->select('e.url AS url, COUNT(e.id) AS clicks, COUNT(DISTINCT e.subscriberId) AS people')
            ->from(CampaignEvent::class, 'e')->where('e.campaignId = :campaign')->andWhere('e.type = :type')->andWhere('e.url IS NOT NULL')
            ->setParameter('campaign', $campaignId)->setParameter('type', EventType::Click->value)
            ->groupBy('e.url')->orderBy('clicks', 'DESC')->addOrderBy('e.url', 'ASC')->setMaxResults(max(1, $limit))
            ->getQuery()->getArrayResult();

        return array_values(array_map(static fn (array $row): array => ['url' => (string) $row['url'], 'clicks' => (int) $row['clicks'], 'people' => (int) $row['people']], $rows));
    }

    public function softBounces(int $subscriberId, DateTimeImmutable $since): int
    {
        return (int) $this->em->createQueryBuilder()->select('COUNT(e.id)')->from(CampaignEvent::class, 'e')
            ->where('e.subscriberId = :id')->andWhere('e.type = :type')->andWhere('e.createdAt >= :since')
            ->setParameter('id', $subscriberId)->setParameter('type', EventType::SoftBounce->value)->setParameter('since', $since)
            ->getQuery()->getSingleScalarResult();
    }

    public function eraseForSubscriber(int $subscriberId): int
    {
        return (int) $this->em->createQueryBuilder()->delete(CampaignEvent::class, 'e')->where('e.subscriberId = :id')->setParameter('id', $subscriberId)->getQuery()->execute();
    }

    public function eraseForCampaign(int $campaignId): int
    {
        return (int) $this->em->createQueryBuilder()->delete(CampaignEvent::class, 'e')->where('e.campaignId = :id')->setParameter('id', $campaignId)->getQuery()->execute();
    }
}
