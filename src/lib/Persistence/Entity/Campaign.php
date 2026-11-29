<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Persistence\Entity;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Masilia\IbexaNewsletter\Campaign\CampaignStatus;
use Masilia\IbexaNewsletter\Campaign\InvalidCampaignChange;

/**
 * A mailing: what it says (a subject, an introduction, Ibexa contents), who gets it (a list), how it looks (the siteaccess whose design
 * and settings are used, and a template), and where it is (draft, scheduled, sending, sent, cancelled).
 *
 * @internal
 */
#[ORM\Entity]
#[ORM\Table(name: 'masilia_newsletter_campaign')]
#[ORM\Index(name: 'IDX_NEWSLETTER_CAMPAIGN_STATUS', columns: ['status', 'scheduled_at'])]
class Campaign
{
    public const string DEFAULT_TEMPLATE = 'emails/newsletter/campaign.html.twig';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::INTEGER)]
    private ?int $id = null;

    /** The line that mail readers show after the subject. */
    #[ORM\Column(type: Types::STRING, length: 255, nullable: true)]
    private ?string $preheader = null;

    /** The template under the design; the one of the package unless a theme brings its own. */
    #[ORM\Column(type: Types::STRING, length: 255)]
    private string $template = self::DEFAULT_TEMPLATE;

    /** Plain text, in paragraphs. */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $intro = null;

    /** @var list<int> The Ibexa contents the mail shows, in order. */
    #[ORM\Column(name: 'content_ids', type: Types::JSON)]
    private array $contentIds = [];

    /** Count the openings and the clicks of this campaign (and only if the site allows it: see the setting `tracking`). */
    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => false])]
    private bool $track = false;

    #[ORM\Column(type: Types::STRING, length: 16)]
    private string $status = 'draft';

    #[ORM\Column(name: 'scheduled_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $scheduledAt = null;

    #[ORM\Column(name: 'started_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $startedAt = null;

    #[ORM\Column(name: 'finished_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $finishedAt = null;

    #[ORM\Column(name: 'created_at', type: Types::DATETIME_IMMUTABLE)]
    private DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'updated_at', type: Types::DATETIME_IMMUTABLE)]
    private DateTimeImmutable $updatedAt;

    public function __construct(#[ORM\Column(type: Types::STRING, length: 255)]
        private string $name, #[ORM\Column(type: Types::STRING, length: 255)]
        private string $subject, /** The identifier of the list whose confirmed subscribers get it. */
        #[ORM\Column(name: 'list_id', type: Types::STRING, length: 64)]
        private string $listId, /** The siteaccess whose settings (the sender, the design) the mail is made with. */
        #[ORM\Column(type: Types::STRING, length: 64)]
        private string $siteaccess)
    {
        $this->createdAt = $this->updatedAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getSubject(): string
    {
        return $this->subject;
    }

    public function getPreheader(): ?string
    {
        return $this->preheader;
    }

    public function getListId(): string
    {
        return $this->listId;
    }

    public function getSiteaccess(): string
    {
        return $this->siteaccess;
    }

    public function getTemplate(): string
    {
        return $this->template;
    }

    public function getIntro(): ?string
    {
        return $this->intro;
    }

    /** @return list<int> */
    public function getContentIds(): array
    {
        return $this->contentIds;
    }

    public function isTracking(): bool
    {
        return $this->track;
    }

    public function getStatus(): CampaignStatus
    {
        return CampaignStatus::from($this->status);
    }

    public function getScheduledAt(): ?DateTimeImmutable
    {
        return $this->scheduledAt;
    }

    public function getStartedAt(): ?DateTimeImmutable
    {
        return $this->startedAt;
    }

    public function getFinishedAt(): ?DateTimeImmutable
    {
        return $this->finishedAt;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): DateTimeImmutable
    {
        return $this->updatedAt;
    }

    /**
     * What the campaign says and to whom: only while it has not started.
     *
     * @param list<int> $contentIds
     */
    public function edit(string $name, string $subject, ?string $preheader, string $listId, string $siteaccess, string $template, ?string $intro, array $contentIds, bool $track = false): self
    {
        $this->assertEditable('changed');
        $this->name = $name;
        $this->subject = $subject;
        $this->preheader = $preheader;
        $this->listId = $listId;
        $this->siteaccess = $siteaccess;
        $this->template = $template;
        $this->intro = $intro;
        $this->track = $track;
        $this->contentIds = array_values(array_unique(array_map(intval(...), $contentIds)));

        return $this->touch();
    }

    /** Waits for a date: the campaign goes out when it comes (`masilia:newsletter:send-due`). */
    public function schedule(DateTimeImmutable $at): self
    {
        $this->assertEditable('scheduled');
        $this->status = CampaignStatus::Scheduled->value;
        $this->scheduledAt = $at;

        return $this->touch();
    }

    /** Back to a draft: no date, nothing waits. */
    public function unschedule(): self
    {
        if ($this->getStatus() !== CampaignStatus::Scheduled) {
            throw InvalidCampaignChange::from($this->getStatus(), 'unscheduled');
        }
        $this->status = CampaignStatus::Draft->value;
        $this->scheduledAt = null;

        return $this->touch();
    }

    /** It goes out now. */
    public function start(?DateTimeImmutable $at = null): self
    {
        $this->assertEditable('sent');
        $this->status = CampaignStatus::Sending->value;
        $this->startedAt = $at ?? new DateTimeImmutable();

        return $this->touch();
    }

    public function finish(?DateTimeImmutable $at = null): self
    {
        if ($this->getStatus() !== CampaignStatus::Sending) {
            throw InvalidCampaignChange::from($this->getStatus(), 'finished');
        }
        $this->status = CampaignStatus::Sent->value;
        $this->finishedAt = $at ?? new DateTimeImmutable();

        return $this->touch();
    }

    /** A campaign that went out takes up again, for the mails that failed. */
    public function reopen(): self
    {
        if ($this->getStatus() !== CampaignStatus::Sent) {
            throw InvalidCampaignChange::from($this->getStatus(), 'reopened');
        }
        $this->status = CampaignStatus::Sending->value;
        $this->finishedAt = null;

        return $this->touch();
    }

    /** Stops it: what was sent was sent, and nothing more goes out. A campaign that is over cannot be cancelled. */
    public function cancel(?DateTimeImmutable $at = null): self
    {
        if ($this->getStatus()->isFinal()) {
            throw InvalidCampaignChange::from($this->getStatus(), 'cancelled');
        }
        $this->status = CampaignStatus::Cancelled->value;
        $this->finishedAt = $at ?? new DateTimeImmutable();

        return $this->touch();
    }

    private function assertEditable(string $action): void
    {
        if (!$this->getStatus()->isEditable()) {
            throw InvalidCampaignChange::from($this->getStatus(), $action);
        }
    }

    private function touch(): self
    {
        $this->updatedAt = new DateTimeImmutable();

        return $this;
    }
}
