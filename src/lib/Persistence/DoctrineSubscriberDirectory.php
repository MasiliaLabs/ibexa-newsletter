<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Persistence;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Masilia\IbexaNewsletter\Persistence\Entity\Subscriber;
use Masilia\IbexaNewsletter\Subscription\SubscriberFilter;
use Masilia\IbexaNewsletter\Subscription\SubscriberPage;
use Masilia\IbexaNewsletter\Subscription\SubscriberStatus;

/**
 * @internal
 */
final readonly class DoctrineSubscriberDirectory implements SubscriberDirectory
{
    private const int BATCH = 200;

    public function __construct(private EntityManagerInterface $em)
    {
    }

    public function search(SubscriberFilter $filter, int $page, int $limit): SubscriberPage
    {
        $page = max(1, $page);
        $limit = max(1, min(200, $limit));

        $total = (int) $this->filtered($filter)->select('COUNT(s.id)')->getQuery()->getSingleScalarResult();
        $items = $this->filtered($filter)
            ->select('s')
            ->orderBy('s.createdAt', 'DESC')
            ->addOrderBy('s.id', 'DESC')
            ->setFirstResult(($page - 1) * $limit)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();

        return new SubscriberPage(array_values($items), $total, $page, $limit);
    }

    public function find(int $id): ?Subscriber
    {
        return $this->em->find(Subscriber::class, $id);
    }

    public function byEmail(string $email): array
    {
        // An address is the same whatever the case it was typed in.
        $found = $this->em->createQueryBuilder()->select('s')->from(Subscriber::class, 's')
            ->where('LOWER(s.email) = :email')->setParameter('email', mb_strtolower(trim($email)))
            ->orderBy('s.id', 'ASC')->getQuery()->getResult();

        return array_values($found);
    }

    public function counts(): array
    {
        $counts = [];
        foreach (SubscriberStatus::cases() as $status) {
            $rows = $this->em->createQueryBuilder()->select('s.listId AS list, COUNT(s.id) AS n')->from(Subscriber::class, 's')->groupBy('s.listId');
            self::inStatus($rows, $status);
            foreach ($rows->getQuery()->getArrayResult() as $row) {
                $list = (string) $row['list'];
                $counts[$list] ??= ['total' => 0, 'pending' => 0, 'confirmed' => 0, 'unsubscribed' => 0, 'rejected' => 0];
                $counts[$list][$status->value] = (int) $row['n'];
                $counts[$list]['total'] += (int) $row['n'];
            }
        }
        ksort($counts);

        return $counts;
    }

    public function each(SubscriberFilter $filter): iterable
    {
        $after = 0;
        while (true) {
            /** @var list<Subscriber> $batch */
            $batch = $this->filtered($filter)->select('s')->andWhere('s.id > :after')->setParameter('after', $after)->orderBy('s.id', 'ASC')->setMaxResults(self::BATCH)->getQuery()->getResult();
            if ($batch === []) {
                return;
            }
            foreach ($batch as $subscriber) {
                yield $subscriber;
                $after = (int) $subscriber->getId();
            }
            $this->em->clear();
        }
    }

    public function momentsSince(string $listId, string $what, DateTimeImmutable $since): array
    {
        $field = $what === 'unsubscribed' ? 's.unsubscribedAt' : 's.createdAt';
        $rows = $this->em->createQueryBuilder()->select($field.' AS at')->from(Subscriber::class, 's')
            ->where('s.listId = :list')->andWhere($field.' >= :since')
            ->setParameter('list', $listId)->setParameter('since', $since)
            ->getQuery()->getArrayResult();

        return array_values(array_map(static fn (array $row): DateTimeImmutable => $row['at'] instanceof DateTimeImmutable ? $row['at'] : new DateTimeImmutable((string) $row['at']), $rows));
    }

    public function remove(Subscriber $subscriber): void
    {
        $this->em->remove($subscriber);
        $this->em->flush();
    }

    private function filtered(SubscriberFilter $filter): QueryBuilder
    {
        $qb = $this->em->createQueryBuilder()->from(Subscriber::class, 's');
        if ($filter->list !== null && $filter->list !== '') {
            $qb->andWhere('s.listId = :list')->setParameter('list', $filter->list);
        }
        if ($filter->lists !== null) {
            // A role limited to some sites sees their lists only; none at all sees nothing.
            $filter->lists === [] ? $qb->andWhere('1 = 0') : $qb->andWhere('s.listId IN (:lists)')->setParameter('lists', $filter->lists);
        }
        if ($filter->status !== null) {
            self::inStatus($qb, $filter->status);
        }
        if ($filter->query !== null && trim($filter->query) !== '') {
            // A text of the address or of the name; the characters that mean something to LIKE mean nothing here ("!" says so, it works in
            // every database, a backslash does not).
            $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower(trim($filter->query))).'%';
            $qb->andWhere("LOWER(s.email) LIKE :query ESCAPE '!' OR LOWER(s.name) LIKE :query ESCAPE '!'")->setParameter('query', $like);
        }

        if ($filter->createdBefore instanceof DateTimeImmutable) {
            $qb->andWhere('s.createdAt < :before')->setParameter('before', $filter->createdBefore);
        }

        return $qb;
    }

    /** The conditions of a status: the same as Subscriber::getStatus(), in the language of the query. */
    private static function inStatus(QueryBuilder $qb, SubscriberStatus $status): void
    {
        match ($status) {
            SubscriberStatus::Rejected => $qb->andWhere('s.rejectedAt IS NOT NULL'),
            SubscriberStatus::Unsubscribed => $qb->andWhere('s.rejectedAt IS NULL')->andWhere('s.isActive = false'),
            SubscriberStatus::Pending => $qb->andWhere('s.rejectedAt IS NULL')->andWhere('s.isActive = true')->andWhere('s.confirmed = false'),
            SubscriberStatus::Confirmed => $qb->andWhere('s.rejectedAt IS NULL')->andWhere('s.isActive = true')->andWhere('s.confirmed = true'),
        };
    }
}
