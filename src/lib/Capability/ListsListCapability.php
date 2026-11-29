<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Capability;

use Masilia\Contracts\IbexaAi\Os\AbstractCapability;
use Masilia\Contracts\IbexaAi\Os\CapabilityResult;
use Masilia\Contracts\IbexaAi\Os\Risk;
use Masilia\IbexaNewsletter\Admin\ListAdmin;
use stdClass;

/**
 * @internal
 */
final class ListsListCapability extends AbstractCapability
{
    public function __construct(private readonly ListAdmin $lists)
    {
    }

    public function name(): string
    {
        return 'newsletter.lists.list';
    }

    public function summary(): string
    {
        return 'The lists of the newsletter, with how many people are in each.';
    }

    public function description(): string
    {
        return 'Lists the lists people subscribe to (identifier, name, description) with the number of people by status: pending, confirmed, unsubscribed, refused. No personal data. Each list says which sites (siteaccesses) have it: a campaign of a site goes to the list of that site.';
    }

    public function inputSchema(): array
    {
        return ['type' => 'object', 'properties' => new stdClass()];
    }

    public function risk(): Risk
    {
        return Risk::READ;
    }

    public function requires(): array
    {
        return [['masilia_newsletter', 'view_subscribers']];
    }

    public function execute(array $arguments): CapabilityResult
    {
        $lists = $this->lists->all();

        return CapabilityResult::ok(sprintf('%d list(s).', count($lists)), ['lists' => $lists]);
    }
}
