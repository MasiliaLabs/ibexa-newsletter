<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Persistence\Entity;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Masilia\IbexaNewsletter\Campaign\DeliveryStatus;

/**
 * The mail of a campaign to one person. The pair (campaign, subscriber) is unique: that is what makes a campaign go out once to each
 * person, whatever happens to the workers. It holds the subscriber's number and no address; erasing a subscriber erases their lines.
 *
 * @internal
 */
#[ORM\Entity]
#[ORM\Table(name: 'masilia_newsletter_delivery')]
#[ORM\UniqueConstraint(name: 'UNIQ_NEWSLETTER_DELIVERY', columns: ['campaign_id', 'subscriber_id'])]
#[ORM\Index(name: 'IDX_NEWSLETTER_DELIVERY_STATUS', columns: ['campaign_id', 'status'])]
#[ORM\Index(name: 'IDX_NEWSLETTER_DELIVERY_SUBSCRIBER', columns: ['subscriber_id'])]
class Delivery
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\Column(type: Types::STRING, length: 16)]
    private string $status = 'pending';

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $error = null;

    #[ORM\Column(type: Types::SMALLINT)]
    private int $attempts = 0;

    #[ORM\Column(name: 'sent_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $sentAt = null;

    public function __construct(
        #[ORM\Column(name: 'campaign_id', type: Types::INTEGER)]
        private int $campaignId,
        #[ORM\Column(name: 'subscriber_id', type: Types::INTEGER)]
        private int $subscriberId
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCampaignId(): int
    {
        return $this->campaignId;
    }

    public function getSubscriberId(): int
    {
        return $this->subscriberId;
    }

    public function getStatus(): DeliveryStatus
    {
        return DeliveryStatus::from($this->status);
    }

    public function getError(): ?string
    {
        return $this->error;
    }

    public function getAttempts(): int
    {
        return $this->attempts;
    }

    public function getSentAt(): ?DateTimeImmutable
    {
        return $this->sentAt;
    }

    public function markSent(?DateTimeImmutable $at = null): self
    {
        ++$this->attempts;
        $this->status = DeliveryStatus::Sent->value;
        $this->error = null;
        $this->sentAt = $at ?? new DateTimeImmutable();

        return $this;
    }

    /** A try that failed: the reason is kept (cut short), and the line can be tried again. */
    public function markFailed(string $error): self
    {
        ++$this->attempts;
        $this->status = DeliveryStatus::Failed->value;
        $this->error = mb_substr($error, 0, 1000);

        return $this;
    }

    public function markSkipped(string $reason): self
    {
        $this->status = DeliveryStatus::Skipped->value;
        $this->error = mb_substr($reason, 0, 1000);

        return $this;
    }
}
