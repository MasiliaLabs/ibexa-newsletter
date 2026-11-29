<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Deliverability;

/**
 * One way a provider (or you) tells the newsletter about bounces and complaints: how to know the call is from them, and what it says.
 *
 * @internal
 */
interface WebhookAdapter
{
    /** The name in the address of the webhook: /newsletter/webhook/<name>. */
    public function name(): string;

    /** Whether the call comes from whoever knows the secret. */
    public function authenticate(WebhookRequest $request, string $secret): bool;

    /**
     * @return list<ProviderEvent>|null The events that matter here (the others are left out); null when the body cannot be read
     */
    public function events(WebhookRequest $request): ?array;
}
