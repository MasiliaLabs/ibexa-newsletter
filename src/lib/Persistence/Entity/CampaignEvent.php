<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Persistence\Entity;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Masilia\IbexaNewsletter\Tracking\EventType;

/**
 * Something that happened to a mail of a campaign. It holds the numbers of the campaign and of the person, no address; erasing a
 * subscriber erases their lines.
 *
 * @internal
 */
#[ORM\Entity]
#[ORM\Table(name: 'masilia_newsletter_event')]
#[ORM\Index(name: 'IDX_NEWSLETTER_EVENT_CAMPAIGN', columns: ['campaign_id', 'type'])]
#[ORM\Index(name: 'IDX_NEWSLETTER_EVENT_SUBSCRIBER', columns: ['subscriber_id', 'type'])]
class CampaignEvent
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\Column(type: Types::STRING, length: 16)]
    private string $type;

    /** The address that was followed (a click). */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $url;

    #[ORM\Column(name: 'created_at', type: Types::DATETIME_IMMUTABLE)]
    private DateTimeImmutable $createdAt;

    public function __construct(EventType $type, #[ORM\Column(name: 'campaign_id', type: Types::INTEGER, nullable: true)]
        private ?int $campaignId, #[ORM\Column(name: 'subscriber_id', type: Types::INTEGER, nullable: true)]
        private ?int $subscriberId, ?string $url = null, ?DateTimeImmutable $at = null)
    {
        $this->type = $type->value;
        $this->url = $url !== null ? mb_substr($url, 0, 2000) : null;
        $this->createdAt = $at ?? new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getType(): EventType
    {
        return EventType::from($this->type);
    }

    public function getCampaignId(): ?int
    {
        return $this->campaignId;
    }

    public function getSubscriberId(): ?int
    {
        return $this->subscriberId;
    }

    public function getUrl(): ?string
    {
        return $this->url;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }
}
