<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Persistence\Entity;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * The trace of an erasure: that somebody was erased from a list, when, and how. It holds nothing about the person (no address, no name,
 * no number that could be linked back to them): it only says that the erasure happened.
 *
 * @internal
 */
#[ORM\Entity]
#[ORM\Table(name: 'masilia_newsletter_erasure')]
class ErasureRecord
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\Column(name: 'erased_at', type: Types::DATETIME_IMMUTABLE)]
    private DateTimeImmutable $erasedAt;

    public function __construct(#[ORM\Column(name: 'list_id', type: Types::STRING, length: 64)]
        private string $listId, /** `admin`, `cli` or `purge` */
        #[ORM\Column(type: Types::STRING, length: 32)]
        private string $source, ?DateTimeImmutable $erasedAt = null)
    {
        $this->erasedAt = $erasedAt ?? new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getListId(): string
    {
        return $this->listId;
    }

    public function getSource(): string
    {
        return $this->source;
    }

    public function getErasedAt(): DateTimeImmutable
    {
        return $this->erasedAt;
    }
}
