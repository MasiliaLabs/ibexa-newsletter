<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Persistence;

use Doctrine\ORM\EntityManagerInterface;
use Masilia\IbexaNewsletter\Persistence\Entity\ErasureRecord;

/**
 * @internal
 */
final readonly class DoctrineErasureStore implements ErasureStore
{
    public function __construct(private EntityManagerInterface $em)
    {
    }

    public function record(string $listId, string $source): void
    {
        $this->em->persist(new ErasureRecord($listId, $source));
        $this->em->flush();
    }

    public function latest(int $limit): array
    {
        return [...$this->em->getRepository(ErasureRecord::class)->findBy([], ['erasedAt' => 'DESC', 'id' => 'DESC'], max(1, $limit))];
    }
}
