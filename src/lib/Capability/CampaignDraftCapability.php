<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Capability;

use Masilia\Contracts\IbexaAi\Os\AbstractCapability;
use Masilia\Contracts\IbexaAi\Os\CapabilityResult;
use Masilia\Contracts\IbexaAi\Os\Preview;
use Masilia\Contracts\IbexaAi\Os\Risk;
use Masilia\IbexaNewsletter\Admin\AdminError;
use Masilia\IbexaNewsletter\Admin\CampaignAdmin;

/**
 * @internal
 */
final class CampaignDraftCapability extends AbstractCapability
{
    public function __construct(private readonly CampaignAdmin $campaigns)
    {
    }

    public function name(): string
    {
        return 'newsletter.campaign.draft';
    }

    public function summary(): string
    {
        return 'Write a newsletter campaign as a draft, from Ibexa contents. Nothing is sent.';
    }

    public function description(): string
    {
        return 'Makes a draft campaign: a subject, an introduction (plain text, a blank line between paragraphs), the contents of the site to show in order (their content ids: each gets its title, a few words, its image and a link), the siteaccess (site) it speaks for: its sender, design and language are used, and it goes to the list of that site. It is only a draft: nobody gets it until newsletter.campaign.send. Use newsletter.lists.list for the lists, and the content tools to find the contents.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'name' => ['type' => 'string', 'description' => 'A name for the campaign, for the team (not in the mail)'],
                'subject' => ['type' => 'string', 'description' => 'The subject of the mail (255 characters at most)'],
                'list' => ['type' => 'string', 'description' => 'Leave it out: a campaign goes to the list of its site. If given, it must be the list of that site (newsletter.lists.list says which site has which list)'],
                'siteaccess' => ['type' => 'string', 'description' => 'The siteaccess (site) whose sender, design and language are used'],
                'preheader' => ['type' => 'string', 'description' => 'The line mail readers show after the subject (optional)'],
                'intro' => ['type' => 'string', 'description' => 'The introduction, plain text (optional)'],
                'content_ids' => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'The Ibexa contents to show, in order (up to 50)'],
                'track' => ['type' => 'boolean', 'description' => 'Count openings and clicks (only if the site allows it; default false)'],
            ],
            'required' => ['name', 'subject', 'siteaccess'],
        ];
    }

    public function risk(): Risk
    {
        return Risk::WRITE;
    }

    public function requires(): array
    {
        return [['masilia_newsletter', 'send']];
    }

    public function examples(): array
    {
        return [['description' => 'A draft with two articles', 'arguments' => ['name' => 'December news', 'subject' => 'What happened in December', 'siteaccess' => 'site', 'intro' => 'Two things to read this month.', 'content_ids' => [115, 116]]]];
    }

    public function preview(array $arguments): Preview
    {
        return new Preview('Write a newsletter draft', [['Name', (string) ($arguments['name'] ?? '')], ['Subject', (string) ($arguments['subject'] ?? '')], ['List', (string) ($arguments['list'] ?? '')], ['Site', (string) ($arguments['siteaccess'] ?? '')], ['Contents', (string) count((array) ($arguments['content_ids'] ?? []))]], ['It is a draft: nothing is sent.']);
    }

    public function execute(array $arguments): CapabilityResult
    {
        try {
            $campaign = $this->campaigns->create([
                'name' => $arguments['name'] ?? '',
                'subject' => $arguments['subject'] ?? '',
                'list' => $arguments['list'] ?? '',
                'siteaccess' => $arguments['siteaccess'] ?? '',
                'preheader' => $arguments['preheader'] ?? '',
                'intro' => $arguments['intro'] ?? '',
                'contents' => $arguments['content_ids'] ?? [],
                'track' => filter_var($arguments['track'] ?? false, FILTER_VALIDATE_BOOLEAN),
            ]);
        } catch (AdminError $e) {
            return CampaignAnswers::refused($e);
        }
        $view = $this->campaigns->view($campaign);

        return CapabilityResult::ok(sprintf('Draft "%s" saved (campaign %d): nothing was sent.', $campaign->getName(), $view['id']), ['campaign' => $view['id'], 'status' => $view['status'], 'contents' => $view['contents'], 'recipients' => $view['recipients']]);
    }
}
