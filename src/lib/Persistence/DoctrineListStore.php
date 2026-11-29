<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Persistence;

use Doctrine\ORM\EntityManagerInterface;
use Masilia\IbexaNewsletter\Persistence\Entity\NewsletterList;

/**
 * @internal
 */
final readonly class DoctrineListStore implements ListStore
{
    public function __construct(private EntityManagerInterface $em)
    {
    }

    public function all(): array
    {
        return [...$this->em->getRepository(NewsletterList::class)->findBy([], ['name' => 'ASC', 'id' => 'ASC'])];
    }

    public function byIdentifier(string $identifier): ?NewsletterList
    {
        return $this->em->getRepository(NewsletterList::class)->findOneBy(['identifier' => $identifier]);
    }

    public function ensure(string $identifier, string $name): NewsletterList
    {
        $list = $this->byIdentifier($identifier);
        if ($list === null) {
            $list = new NewsletterList($identifier, $name);
            $this->add($list);
        }

        return $list;
    }

    public function add(NewsletterList $list): void
    {
        $this->em->persist($list);
        $this->em->flush();
    }

    public function remove(NewsletterList $list): void
    {
        $this->em->remove($list);
        $this->em->flush();
    }

    public function save(): void
    {
        $this->em->flush();
    }
}
