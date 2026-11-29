<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Admin;

use DateTimeImmutable;
use InvalidArgumentException;
use Masilia\IbexaNewsletter\Campaign\CampaignRenderer;
use Masilia\IbexaNewsletter\Campaign\CampaignSender;
use Masilia\IbexaNewsletter\Campaign\CampaignStatus;
use Masilia\IbexaNewsletter\Campaign\InvalidCampaignChange;
use Masilia\IbexaNewsletter\Campaign\SendingSettings;
use Masilia\IbexaNewsletter\Campaign\SiteAccessChoices;
use Masilia\IbexaNewsletter\Campaign\SiteLists;
use Masilia\IbexaNewsletter\Persistence\CampaignStore;
use Masilia\IbexaNewsletter\Persistence\DeliveryStore;
use Masilia\IbexaNewsletter\Persistence\Entity\Campaign;
use Masilia\IbexaNewsletter\Persistence\EventStore;
use Masilia\IbexaNewsletter\Persistence\ListStore;
use Masilia\IbexaNewsletter\Persistence\SubscriberDirectory;
use Masilia\IbexaNewsletter\Security\NewsletterAccess;
use Throwable;

/**
 * The campaigns, as the admin changes them: made and edited (checked), previewed, tried on a few addresses, scheduled, sent (after
 * the confirmation that the number of people and, for a big list, the name of the campaign give), cancelled, tried again, deleted.
 *
 * @internal
 */
final readonly class CampaignAdmin
{
    private const string TEMPLATE = '#^emails/[A-Za-z0-9_\-/]+\.html\.twig$#';
    private const int MAX_CONTENTS = 50;

    public function __construct(
        private CampaignStore $campaigns,
        private DeliveryStore $deliveries,
        private ListStore $lists,
        private SubscriberDirectory $directory,
        private SiteAccessChoices $siteAccesses,
        private SiteLists $siteLists,
        private CampaignRenderer $renderer,
        private CampaignSender $sender,
        private SendingSettings $settings,
        private ContentNames $names,
        private EventStore $events,
        private NewsletterAccess $access,
    ) {
    }

    /** @return list<Campaign> */
    public function all(): array
    {
        $allowed = $this->access->allowedSiteAccesses('send');

        return $allowed === null ? $this->campaigns->all() : array_values(array_filter($this->campaigns->all(), static fn (Campaign $c): bool => in_array($c->getSiteaccess(), $allowed, true)));
    }

    public function get(int $id): Campaign
    {
        $campaign = $this->campaigns->find($id) ?? throw AdminError::notFound(sprintf('There is no campaign %d.', $id));
        $this->guard($campaign->getSiteaccess());

        return $campaign;
    }

    /** Whether the role may send for this site; refused with a 403 if not. */
    private function guard(string $siteaccess): void
    {
        if (!$this->access->canSiteAccess($siteaccess, 'send')) {
            throw AdminError::forbidden(sprintf('Your role does not cover the site "%s" for this.', $siteaccess));
        }
    }

    /**
     * The sites a campaign can speak for, each with its list (a campaign goes to the list of its site).
     *
     * @return list<array{name: string, list: string}>
     */
    public function sites(): array
    {
        $allowed = $this->access->allowedSiteAccesses('send');
        $names = array_values(array_filter($this->siteAccesses->names(), static fn (string $name): bool => $allowed === null || in_array($name, $allowed, true)));

        return array_map(fn (string $name): array => ['name' => $name, 'list' => (string) $this->siteLists->listOf($name)], $names);
    }

    /**
     * What the pages need to show a campaign: the campaign, its contents by name, how many mails are where, and how many people it would
     * go to now (for one that has not gone out).
     *
     * @return array<string, mixed>
     */
    public function view(Campaign $campaign): array
    {
        $id = (int) $campaign->getId();
        $recipients = $this->sender->recipients($campaign);

        return [
            'id' => $id,
            'name' => $campaign->getName(),
            'subject' => $campaign->getSubject(),
            'preheader' => $campaign->getPreheader(),
            'list' => $campaign->getListId(),
            'siteaccess' => $campaign->getSiteaccess(),
            'template' => $campaign->getTemplate(),
            'track' => $campaign->isTracking(),
            'intro' => $campaign->getIntro(),
            'contents' => $this->names->for($campaign->getContentIds()),
            'status' => $campaign->getStatus()->value,
            'editable' => $campaign->getStatus()->isEditable(),
            'scheduledAt' => $campaign->getScheduledAt()?->format(DATE_ATOM),
            'startedAt' => $campaign->getStartedAt()?->format(DATE_ATOM),
            'finishedAt' => $campaign->getFinishedAt()?->format(DATE_ATOM),
            'createdAt' => $campaign->getCreatedAt()->format(DATE_ATOM),
            'counts' => $this->deliveries->counts($id),
            'recipients' => $campaign->getStatus()->isEditable() ? $recipients : null,
            'confirmName' => $this->needsName($recipients),
        ];
    }

    /** @param array<string, mixed> $data */
    public function create(array $data): Campaign
    {
        $fields = $this->checked($data);
        $campaign = new Campaign($fields['name'], $fields['subject'], $fields['list'], $fields['siteaccess']);
        $campaign->edit($fields['name'], $fields['subject'], $fields['preheader'], $fields['list'], $fields['siteaccess'], $fields['template'], $fields['intro'], $fields['contents'], $fields['track']);
        $this->campaigns->add($campaign);

        return $campaign;
    }

    /** @param array<string, mixed> $data */
    public function update(int $id, array $data): Campaign
    {
        $campaign = $this->get($id);
        $fields = $this->checked($data);

        return $this->change(function () use ($campaign, $fields): Campaign {
            $campaign->edit($fields['name'], $fields['subject'], $fields['preheader'], $fields['list'], $fields['siteaccess'], $fields['template'], $fields['intro'], $fields['contents'], $fields['track']);
            $this->campaigns->save();

            return $campaign;
        });
    }

    /** A campaign that has not started (or that was cancelled) can be deleted, with its lines. */
    public function delete(int $id): void
    {
        $campaign = $this->get($id);
        if (!in_array($campaign->getStatus(), [CampaignStatus::Draft, CampaignStatus::Scheduled, CampaignStatus::Cancelled], true)) {
            throw AdminError::conflict(sprintf('A campaign that is %s cannot be deleted.', $campaign->getStatus()->value));
        }
        $this->deliveries->eraseForCampaign($id);
        $this->events->eraseForCampaign($id);
        $this->campaigns->remove($campaign);
    }

    /** @return array{subject: string, html: string, text: string, from: string} */
    public function preview(int $id): array
    {
        $campaign = $this->get($id);
        try {
            $rendered = $this->renderer->render($campaign);
        } catch (Throwable $e) {
            throw AdminError::invalid('The campaign cannot be made: '.$e->getMessage());
        }

        return ['subject' => $rendered->subject, 'html' => $rendered->html, 'text' => $rendered->text, 'from' => $rendered->fromAddress];
    }

    /** @param list<string> $addresses */
    public function test(int $id, array $addresses): int
    {
        $campaign = $this->get($id);
        try {
            return $this->sender->sendTest($campaign, $addresses);
        } catch (InvalidArgumentException $e) {
            throw AdminError::invalid($e->getMessage(), [['path' => 'addresses', 'message' => $e->getMessage()]]);
        } catch (Throwable $e) {
            throw AdminError::invalid('The test could not be sent: '.$e->getMessage());
        }
    }

    public function schedule(int $id, string $at): Campaign
    {
        $campaign = $this->get($id);
        try {
            $when = new DateTimeImmutable($at);
        } catch (Throwable) {
            throw AdminError::invalid('That is not a date.', [['path' => 'at', 'message' => 'A date and a time, with their time zone.']]);
        }
        if ($when <= new DateTimeImmutable()) {
            throw AdminError::invalid('The date is past.', [['path' => 'at', 'message' => 'Choose a date in the future.']]);
        }

        return $this->change(function () use ($campaign, $when): Campaign {
            $campaign->schedule($when);
            $this->campaigns->save();

            return $campaign;
        });
    }

    public function unschedule(int $id): Campaign
    {
        $campaign = $this->get($id);

        return $this->change(function () use ($campaign): Campaign {
            $campaign->unschedule();
            $this->campaigns->save();

            return $campaign;
        });
    }

    /**
     * Sends it for real. The person who asked saw a number of people: if the list has changed since, it is asked again. For a big list the
     * name of the campaign has to be typed.
     */
    public function send(int $id, int $expectedRecipients, ?string $typedName): Campaign
    {
        $campaign = $this->get($id);
        if (!$campaign->getStatus()->isEditable()) {
            throw AdminError::conflict(sprintf('A campaign that is %s cannot be sent.', $campaign->getStatus()->value));
        }
        $recipients = $this->sender->recipients($campaign);
        if ($recipients === 0) {
            throw AdminError::invalid('Nobody has confirmed their subscription to this list: there is nobody to send to.');
        }
        if ($recipients !== $expectedRecipients) {
            throw AdminError::conflict(sprintf('The list now has %d people, you saw %d: look again, then send.', $recipients, $expectedRecipients));
        }
        if ($this->needsName($recipients) && trim((string) $typedName) !== $campaign->getName()) {
            throw AdminError::invalid('Type the name of the campaign to send it to so many people.', [['path' => 'confirm', 'message' => 'The name of the campaign, as it is written.']]);
        }
        // What cannot be made is told now, to the person who asks, not found out by the worker for each of the people.
        $this->preview($id);

        return $this->change(function () use ($campaign): Campaign {
            $this->sender->queue($campaign);

            return $campaign;
        });
    }

    public function cancel(int $id): int
    {
        $campaign = $this->get($id);

        try {
            return $this->sender->cancel($campaign);
        } catch (InvalidCampaignChange $e) {
            throw AdminError::conflict($e->getMessage());
        }
    }

    /** @return int How many people wait again */
    public function retry(int $id): int
    {
        $campaign = $this->get($id);

        try {
            return $this->sender->retry($campaign);
        } catch (InvalidCampaignChange $e) {
            throw AdminError::conflict($e->getMessage());
        }
    }

    /**
     * What happened to the mails: how many are where, and the ones that failed with the reason (the address, if the person is still there).
     *
     * @return array{counts: array<string, int>, failed: list<array{email: ?string, error: ?string, attempts: int}>}
     */
    public function report(int $id): array
    {
        $this->get($id);
        $failed = [];
        foreach ($this->deliveries->failed($id) as $line) {
            $failed[] = ['email' => $this->directory->find($line->getSubscriberId())?->getEmail(), 'error' => $line->getError(), 'attempts' => $line->getAttempts()];
        }

        return ['counts' => $this->deliveries->counts($id), 'failed' => $failed];
    }

    /** Whether so many people ask for the name of the campaign to be typed. */
    public function needsName(int $recipients): bool
    {
        return $recipients > 0 && ($this->settings->confirmAbove === 0 || $recipients > $this->settings->confirmAbove);
    }

    /**
     * @param callable(): Campaign $change
     */
    private function change(callable $change): Campaign
    {
        try {
            return $change();
        } catch (InvalidCampaignChange $e) {
            throw AdminError::conflict($e->getMessage());
        }
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array{name: string, subject: string, preheader: ?string, list: string, siteaccess: string, template: string, intro: ?string, contents: list<int>, track: bool}
     */
    private function checked(array $data): array
    {
        $text = static fn (string $key): string => is_string($data[$key] ?? null) ? trim($data[$key]) : '';
        $name = $text('name');
        $subject = $text('subject');
        $preheader = $text('preheader');
        $asked = $text('list');
        $siteaccess = $text('siteaccess');
        $template = $text('template') === '' ? Campaign::DEFAULT_TEMPLATE : $text('template');
        $intro = $text('intro');
        $contents = array_values(array_unique(array_filter(array_map(static fn (mixed $id): int => is_int($id) ? $id : (is_string($id) && ctype_digit($id) ? (int) $id : 0), is_array($data['contents'] ?? null) ? $data['contents'] : []), static fn (int $id): bool => $id > 0)));

        $problems = [];
        $require = static function (bool $ok, string $path, string $message) use (&$problems): void {
            if (!$ok) {
                $problems[] = ['path' => $path, 'message' => $message];
            }
        };
        $require($name !== '' && mb_strlen($name) <= 255, 'name', 'A name of 1 to 255 characters.');
        $require($subject !== '' && mb_strlen($subject) <= 255, 'subject', 'A subject of 1 to 255 characters.');
        $require(mb_strlen($preheader) <= 255, 'preheader', '255 characters at most.');
        $require(in_array($siteaccess, $this->siteAccesses->names(), true), 'siteaccess', 'Choose one of the sites.');
        if (in_array($siteaccess, $this->siteAccesses->names(), true)) {
            $this->guard($siteaccess);
        }
        // The list is the site's: it is not chosen, and a list that is not the site's is refused.
        $list = $this->siteLists->listOf($siteaccess) ?? '';
        $require($asked === '' || $list === '' || $asked === $list, 'list', sprintf('The list of this site is "%s": a campaign goes to the list of its site.', $list));
        $require(preg_match(self::TEMPLATE, $template) === 1 && !str_contains($template, '..'), 'template', 'A template under emails/, ending in .html.twig.');
        $require(mb_strlen($intro) <= 5000, 'intro', '5000 characters at most.');
        $require(count($contents) <= self::MAX_CONTENTS, 'contents', sprintf('%d contents at most.', self::MAX_CONTENTS));
        if ($problems !== []) {
            throw AdminError::invalid('The campaign is not valid.', $problems);
        }
        // The list of a site that nobody subscribed to yet has no row: it is made, named like its identifier, so that it can be shown and sent to.
        $this->lists->ensure($list, $list);

        return ['name' => $name, 'subject' => $subject, 'preheader' => $preheader === '' ? null : $preheader, 'list' => $list, 'siteaccess' => $siteaccess, 'template' => $template, 'intro' => $intro === '' ? null : $intro, 'contents' => $contents, 'track' => ($data['track'] ?? false) === true];
    }
}
