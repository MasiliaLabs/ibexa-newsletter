<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Persistence\Entity;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * A list of subscribers: what people subscribe to. Its identifier is the `list_id` that the sites give in their settings, so that the
 * sites that give the same one share it.
 *
 * @internal
 */
#[ORM\Entity]
#[ORM\Table(name: 'masilia_newsletter_list')]
#[ORM\UniqueConstraint(name: 'UNIQ_NEWSLETTER_LIST_IDENTIFIER', columns: ['identifier'])]
class NewsletterList
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\Column(name: 'created_at', type: Types::DATETIME_IMMUTABLE)]
    private DateTimeImmutable $createdAt;

    public function __construct(#[ORM\Column(type: Types::STRING, length: 64)]
        private string $identifier, #[ORM\Column(type: Types::STRING, length: 255)]
        private string $name, #[ORM\Column(type: Types::TEXT, nullable: true)]
        private ?string $description = null)
    {
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getIdentifier(): string
    {
        return $this->identifier;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): self
    {
        $this->name = $name;

        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): self
    {
        $this->description = $description;

        return $this;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }
}
