<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Persistence;

use Doctrine\ORM\EntityManagerInterface;
use Masilia\IbexaNewsletter\Campaign\DeliveryStatus;
use Masilia\IbexaNewsletter\Persistence\Entity\Delivery;
use Masilia\IbexaNewsletter\Persistence\Entity\Subscriber;

/**
 * @internal
 */
final readonly class DoctrineDeliveryStore implements DeliveryStore
{
    public function __construct(private EntityManagerInterface $em)
    {
    }

    public function prepare(int $campaignId, string $listId): int
    {
        $subscribers = $this->em->getClassMetadata(Subscriber::class);
        $deliveries = $this->em->getClassMetadata(Delivery::class);
        $table = $subscribers->getTableName();
        $column = static fn (string $field): string => $subscribers->getColumnName($field);
        // The same conditions as the status "confirmed" of a subscriber.
        $sql = sprintf(
            'INSERT INTO %1$s (%2$s, %3$s, %4$s, %5$s) SELECT :campaign, s.id, :pending, 0 FROM %6$s s WHERE s.%7$s = :list AND s.%8$s IS NULL AND s.%9$s = :true AND s.%10$s = :true AND NOT EXISTS (SELECT 1 FROM %1$s d WHERE d.%2$s = :campaign AND d.%3$s = s.id)',
            $deliveries->getTableName(),
            $deliveries->getColumnName('campaignId'),
            $deliveries->getColumnName('subscriberId'),
            $deliveries->getColumnName('status'),
            $deliveries->getColumnName('attempts'),
            $table,
            $column('listId'),
            $column('rejectedAt'),
            $column('isActive'),
            $column('confirmed'),
        );

        return (int) $this->em->getConnection()->executeStatement($sql, ['campaign' => $campaignId, 'pending' => DeliveryStatus::Pending->value, 'list' => $listId, 'true' => 1]);
    }

    public function claim(Delivery $delivery): bool
    {
        $claimed = (int) $this->em->createQueryBuilder()->update(Delivery::class, 'd')
            ->set('d.status', ':sending')->where('d.id = :id')->andWhere('d.status = :pending')
            ->setParameter('sending', DeliveryStatus::Sending->value)->setParameter('pending', DeliveryStatus::Pending->value)->setParameter('id', $delivery->getId())
            ->getQuery()->execute();

        return $claimed === 1;
    }

    public function retry(int $campaignId, int $maxAttempts): int
    {
        return (int) $this->em->createQueryBuilder()->update(Delivery::class, 'd')
            ->set('d.status', ':pending')
            ->where('d.campaignId = :campaign')->andWhere('((d.status = :failed AND d.attempts < :max) OR d.status = :sending)')
            ->setParameter('pending', DeliveryStatus::Pending->value)->setParameter('failed', DeliveryStatus::Failed->value)->setParameter('sending', DeliveryStatus::Sending->value)
            ->setParameter('campaign', $campaignId)->setParameter('max', $maxAttempts)
            ->getQuery()->execute();
    }

    public function pending(int $campaignId, int $limit, int $afterId = 0): array
    {
        $found = $this->em->createQueryBuilder()->select('d')->from(Delivery::class, 'd')
            ->where('d.campaignId = :campaign')->andWhere('d.status = :status')->andWhere('d.id > :after')
            ->setParameter('campaign', $campaignId)->setParameter('status', DeliveryStatus::Pending->value)->setParameter('after', $afterId)
            ->orderBy('d.id', 'ASC')->setMaxResults(max(1, $limit))
            ->getQuery()->getResult();

        return array_values($found);
    }

    public function failed(int $campaignId, int $limit = 100): array
    {
        return [...$this->em->getRepository(Delivery::class)->findBy(['campaignId' => $campaignId, 'status' => DeliveryStatus::Failed->value], ['id' => 'ASC'], max(1, $limit))];
    }

    public function counts(int $campaignId): array
    {
        $counts = array_fill_keys(array_map(static fn (DeliveryStatus $s): string => $s->value, DeliveryStatus::cases()), 0);
        $rows = $this->em->createQueryBuilder()->select('d.status AS status, COUNT(d.id) AS n')->from(Delivery::class, 'd')
            ->where('d.campaignId = :campaign')->setParameter('campaign', $campaignId)->groupBy('d.status')
            ->getQuery()->getArrayResult();
        foreach ($rows as $row) {
            $counts[(string) $row['status']] = (int) $row['n'];
        }

        return $counts;
    }

    public function find(int $campaignId, int $subscriberId): ?Delivery
    {
        return $this->em->getRepository(Delivery::class)->findOneBy(['campaignId' => $campaignId, 'subscriberId' => $subscriberId]);
    }

    public function save(): void
    {
        $this->em->flush();
    }

    public function eraseForSubscriber(int $subscriberId): int
    {
        return $this->delete('d.subscriberId = :id', $subscriberId);
    }

    public function eraseForCampaign(int $campaignId): int
    {
        return $this->delete('d.campaignId = :id', $campaignId);
    }

    public function latestCampaignFor(int $subscriberId): ?int
    {
        $id = $this->em->createQueryBuilder()->select('MAX(d.campaignId)')->from(Delivery::class, 'd')
            ->where('d.subscriberId = :id')->andWhere('d.status = :sent')
            ->setParameter('id', $subscriberId)->setParameter('sent', DeliveryStatus::Sent->value)
            ->getQuery()->getSingleScalarResult();

        return $id === null ? null : (int) $id;
    }

    public function skipPendingFor(int $subscriberId, string $reason): int
    {
        return (int) $this->em->createQueryBuilder()->update(Delivery::class, 'd')
            ->set('d.status', ':skipped')->set('d.error', ':reason')
            ->where('d.subscriberId = :id')->andWhere('d.status = :pending')
            ->setParameter('skipped', DeliveryStatus::Skipped->value)->setParameter('reason', $reason)
            ->setParameter('id', $subscriberId)->setParameter('pending', DeliveryStatus::Pending->value)
            ->getQuery()->execute();
    }

    public function skipPending(int $campaignId, string $reason): int
    {
        return (int) $this->em->createQueryBuilder()->update(Delivery::class, 'd')
            ->set('d.status', ':skipped')->set('d.error', ':reason')
            ->where('d.campaignId = :campaign')->andWhere('d.status = :pending')
            ->setParameter('skipped', DeliveryStatus::Skipped->value)->setParameter('reason', $reason)
            ->setParameter('campaign', $campaignId)->setParameter('pending', DeliveryStatus::Pending->value)
            ->getQuery()->execute();
    }

    private function delete(string $where, int $id): int
    {
        return (int) $this->em->createQueryBuilder()->delete(Delivery::class, 'd')->where($where)->setParameter('id', $id)->getQuery()->execute();
    }
}
