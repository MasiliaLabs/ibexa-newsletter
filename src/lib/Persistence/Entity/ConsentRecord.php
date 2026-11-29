<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Persistence\Entity;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * The proof that a person agreed to receive a list: when, from where (an address made too coarse to point at them), and what they
 * were told. It is linked to the subscriber by its number, not by a foreign key: erasing a subscriber erases their records.
 *
 * @internal
 */
#[ORM\Entity]
#[ORM\Table(name: 'masilia_newsletter_consent')]
#[ORM\Index(name: 'IDX_NEWSLETTER_CONSENT_SUBSCRIBER', columns: ['subscriber_id'])]
class ConsentRecord
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\Column(name: 'given_at', type: Types::DATETIME_IMMUTABLE)]
    private DateTimeImmutable $givenAt;

    public function __construct(#[ORM\Column(name: 'subscriber_id', type: Types::INTEGER)]
        private int $subscriberId, #[ORM\Column(name: 'list_id', type: Types::STRING, length: 64)]
        private string $listId, /** What the person was told when they agreed. */
        #[ORM\Column(type: Types::TEXT)]
        private string $text, /** The version of that text, so that a change of it is known when the proof is read. */
        #[ORM\Column(type: Types::STRING, length: 32)]
        private string $version, #[ORM\Column(type: Types::STRING, length: 45, nullable: true)]
        private ?string $ip, #[ORM\Column(type: Types::STRING, length: 32)]
        private string $source, ?DateTimeImmutable $givenAt = null)
    {
        $this->givenAt = $givenAt ?? new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getSubscriberId(): int
    {
        return $this->subscriberId;
    }

    public function getListId(): string
    {
        return $this->listId;
    }

    public function getGivenAt(): DateTimeImmutable
    {
        return $this->givenAt;
    }

    public function getIp(): ?string
    {
        return $this->ip;
    }

    public function getText(): string
    {
        return $this->text;
    }

    public function getVersion(): string
    {
        return $this->version;
    }

    public function getSource(): string
    {
        return $this->source;
    }
}
