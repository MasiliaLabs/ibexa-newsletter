<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Capability;

use Masilia\Contracts\IbexaAi\Os\AbstractCapability;
use Masilia\Contracts\IbexaAi\Os\CapabilityResult;
use Masilia\Contracts\IbexaAi\Os\Risk;
use Masilia\IbexaNewsletter\Admin\AdminError;
use Masilia\IbexaNewsletter\Admin\CampaignAdmin;
use Masilia\IbexaNewsletter\Stats\Dashboard;

/**
 * @internal
 */
final class CampaignReportCapability extends AbstractCapability
{
    public function __construct(
        private readonly CampaignAdmin $campaigns,
        private readonly Dashboard $dashboard,
    ) {
    }

    public function name(): string
    {
        return 'newsletter.campaign.report';
    }

    public function summary(): string
    {
        return 'The campaigns, or the numbers of one: sent, failed, bounced, complaints, who left, and openings and clicks when measured.';
    }

    public function description(): string
    {
        return 'Without `campaign`: lists the campaigns (number, name, subject, status, list). With it: how far it is (mails sent, failed, waiting), the bounces, complaints and departures, and, if the campaign was measured, the openings and clicks with the links followed. Rates are of the mails sent. Addresses are not given.';
    }

    public function inputSchema(): array
    {
        return ['type' => 'object', 'properties' => ['campaign' => ['type' => 'integer', 'description' => 'The number of a campaign; leave it out to list them']]];
    }

    public function risk(): Risk
    {
        return Risk::READ;
    }

    public function requires(): array
    {
        return [['masilia_newsletter', 'send']];
    }

    public function execute(array $arguments): CapabilityResult
    {
        if (!isset($arguments['campaign'])) {
            $rows = array_map(static fn (array $v): array => ['campaign' => $v['id'], 'name' => $v['name'], 'subject' => $v['subject'], 'status' => $v['status'], 'list' => $v['list']], array_map($this->campaigns->view(...), $this->campaigns->all()));

            return CapabilityResult::ok(sprintf('%d campaign(s).', count($rows)), ['campaigns' => $rows]);
        }
        try {
            $stats = $this->dashboard->campaign(CampaignAnswers::id($arguments));
        } catch (AdminError $e) {
            return CampaignAnswers::refused($e);
        }

        return CapabilityResult::ok(sprintf('"%s": %d sent, %d failed, %d waiting.', $stats['name'], $stats['mails']['sent'], $stats['mails']['failed'], $stats['mails']['pending']), $stats);
    }
}
