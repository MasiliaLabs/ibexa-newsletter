<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Persistence;

use Doctrine\ORM\EntityManagerInterface;
use LogicException;
use Masilia\IbexaNewsletter\Persistence\Entity\ConsentRecord;
use Masilia\IbexaNewsletter\Persistence\Entity\Subscriber;

/**
 * @internal
 */
final readonly class DoctrineConsentStore implements ConsentStore
{
    public function __construct(private EntityManagerInterface $em)
    {
    }

    public function record(Subscriber $subscriber, string $text, string $version, ?string $ip, string $source): void
    {
        $id = $subscriber->getId() ?? throw new LogicException('A consent is recorded for a subscriber that is kept.');

        $this->em->persist(new ConsentRecord($id, $subscriber->getListId(), $text, $version, $ip, $source));
        $this->em->flush();
    }

    public function forSubscriber(int $subscriberId): array
    {
        return [...$this->em->getRepository(ConsentRecord::class)->findBy(['subscriberId' => $subscriberId], ['givenAt' => 'ASC', 'id' => 'ASC'])];
    }

    public function eraseFor(int $subscriberId): int
    {
        $records = $this->forSubscriber($subscriberId);
        foreach ($records as $record) {
            $this->em->remove($record);
        }
        $this->em->flush();

        return count($records);
    }
}
