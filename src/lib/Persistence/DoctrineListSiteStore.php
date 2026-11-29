<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Persistence;

use Doctrine\ORM\EntityManagerInterface;
use Masilia\IbexaNewsletter\Persistence\Entity\ListSite;

/**
 * @internal
 */
final class DoctrineListSiteStore implements ListSiteStore
{
    /** @var array<string, string>|null What was read, for the request */
    private ?array $links = null;

    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    public function all(): array
    {
        if ($this->links === null) {
            $this->links = [];
            foreach ($this->em->getRepository(ListSite::class)->findAll() as $link) {
                $this->links[$link->getSiteaccess()] = $link->getListId();
            }
        }

        return $this->links;
    }

    public function listOf(string $siteaccess): ?string
    {
        return $this->all()[$siteaccess] ?? null;
    }

    public function replace(string $list, array $siteaccesses): void
    {
        $siteaccesses = array_values(array_unique($siteaccesses));
        $current = $this->em->getRepository(ListSite::class)->findAll();
        foreach ($current as $link) {
            if (in_array($link->getSiteaccess(), $siteaccesses, true) || $link->getListId() === $list) {
                // A siteaccess has one list: it leaves the one it had; and a siteaccess of this list that is not asked for lets go of it.
                $this->em->remove($link);
            }
        }
        $this->em->flush();
        foreach ($siteaccesses as $siteaccess) {
            $this->em->persist(new ListSite($siteaccess, $list));
        }
        $this->em->flush();
        $this->links = null;
    }

    public function forget(string $list): void
    {
        $this->em->createQueryBuilder()->delete(ListSite::class, 'l')->where('l.listId = :list')->setParameter('list', $list)->getQuery()->execute();
        $this->links = null;
    }
}
