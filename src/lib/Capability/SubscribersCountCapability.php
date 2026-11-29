<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Capability;

use Masilia\Contracts\IbexaAi\Os\AbstractCapability;
use Masilia\Contracts\IbexaAi\Os\CapabilityResult;
use Masilia\Contracts\IbexaAi\Os\Risk;
use Masilia\IbexaNewsletter\Admin\ListAdmin;

/**
 * @internal
 */
final class SubscribersCountCapability extends AbstractCapability
{
    public function __construct(private readonly ListAdmin $lists)
    {
    }

    public function name(): string
    {
        return 'newsletter.subscribers.count';
    }

    public function summary(): string
    {
        return 'How many people are subscribed, by status, in a list or in all of them.';
    }

    public function description(): string
    {
        return 'Counts the subscribers: pending (not confirmed), confirmed (they get the campaigns), unsubscribed and refused (an address that bounced or complained). Only numbers, no address or name: use newsletter.subscribers.list to see people.';
    }

    public function inputSchema(): array
    {
        return ['type' => 'object', 'properties' => ['list' => ['type' => 'string', 'description' => 'The identifier of a list (see newsletter.lists.list). Default: all the lists together']]];
    }

    public function risk(): Risk
    {
        return Risk::READ;
    }

    public function requires(): array
    {
        return [['masilia_newsletter', 'view_subscribers']];
    }

    public function validate(array $arguments): ?string
    {
        $list = $arguments['list'] ?? null;
        if (is_string($list) && $list !== '' && !in_array($list, array_column($this->lists->all(), 'identifier'), true)) {
            return sprintf('There is no list "%s": see newsletter.lists.list.', $list);
        }

        return null;
    }

    public function execute(array $arguments): CapabilityResult
    {
        $only = isset($arguments['list']) && is_string($arguments['list']) && $arguments['list'] !== '' ? $arguments['list'] : null;
        $counts = ['total' => 0, 'pending' => 0, 'confirmed' => 0, 'unsubscribed' => 0, 'rejected' => 0];
        foreach ($this->lists->all() as $list) {
            if ($only === null || $list['identifier'] === $only) {
                foreach ($counts as $status => $n) {
                    $counts[$status] = $n + $list['counts'][$status];
                }
            }
        }

        return CapabilityResult::ok(sprintf('%d subscriber(s), %d confirmed.', $counts['total'], $counts['confirmed']), ['list' => $only, 'counts' => $counts]);
    }
}
