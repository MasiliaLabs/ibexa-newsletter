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
final class CampaignTestSendCapability extends AbstractCapability
{
    public function __construct(private readonly CampaignAdmin $campaigns)
    {
    }

    public function name(): string
    {
        return 'newsletter.campaign.test_send';
    }

    public function summary(): string
    {
        return 'Send a test of a campaign to 1 to 5 addresses (marked as a test, nothing is recorded).';
    }

    public function description(): string
    {
        return 'Writes the mail of the campaign to the addresses given only, with "[Test]" in its subject and no personal link. It does not count in any statistics and does not touch the subscribers. Use it before newsletter.campaign.send, with the address of the person who is asking.';
    }

    public function inputSchema(): array
    {
        return ['type' => 'object', 'properties' => ['campaign' => ['type' => 'integer', 'description' => 'The number of the campaign'], 'addresses' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => '1 to 5 e-mail addresses']], 'required' => ['campaign', 'addresses']];
    }

    public function risk(): Risk
    {
        return Risk::WRITE;
    }

    public function requires(): array
    {
        return [['masilia_newsletter', 'send']];
    }

    public function preview(array $arguments): Preview
    {
        return new Preview('Send a test of a campaign', [['Campaign', (string) CampaignAnswers::id($arguments)], ['To', implode(', ', array_map(strval(...), array_filter((array) ($arguments['addresses'] ?? []), is_string(...))))]], ['Only these addresses get it; it is marked as a test.']);
    }

    public function execute(array $arguments): CapabilityResult
    {
        try {
            $sent = $this->campaigns->test(CampaignAnswers::id($arguments), array_values(array_filter((array) ($arguments['addresses'] ?? []), is_string(...))));
        } catch (AdminError $e) {
            return CampaignAnswers::refused($e);
        }

        return CapabilityResult::ok(sprintf('The test was sent to %d address(es).', $sent), ['sent' => $sent]);
    }
}
