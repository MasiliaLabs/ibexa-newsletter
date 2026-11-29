<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Persistence;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Masilia\IbexaNewsletter\Campaign\CampaignStatus;
use Masilia\IbexaNewsletter\Persistence\Entity\Campaign;

/**
 * @internal
 */
final readonly class DoctrineCampaignStore implements CampaignStore
{
    public function __construct(private EntityManagerInterface $em)
    {
    }

    public function find(int $id): ?Campaign
    {
        return $this->em->find(Campaign::class, $id);
    }

    public function all(?CampaignStatus $status = null): array
    {
        $criteria = $status instanceof CampaignStatus ? ['status' => $status->value] : [];

        return [...$this->em->getRepository(Campaign::class)->findBy($criteria, ['createdAt' => 'DESC', 'id' => 'DESC'])];
    }

    public function due(DateTimeImmutable $now): array
    {
        $due = $this->em->createQueryBuilder()->select('c')->from(Campaign::class, 'c')
            ->where('c.status = :status')->andWhere('c.scheduledAt <= :now')
            ->setParameter('status', CampaignStatus::Scheduled->value)->setParameter('now', $now)
            ->orderBy('c.scheduledAt', 'ASC')->addOrderBy('c.id', 'ASC')
            ->getQuery()->getResult();

        return array_values($due);
    }

    public function add(Campaign $campaign): void
    {
        $this->em->persist($campaign);
        $this->em->flush();
    }

    public function save(): void
    {
        $this->em->flush();
    }

    public function remove(Campaign $campaign): void
    {
        $this->em->remove($campaign);
        $this->em->flush();
    }
}
