<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Deliverability;

/**
 * What the providers that cannot sign a call with our key have in common: the address of the webhook carries the secret (`?token=…`),
 * or a header `X-Webhook-Token`, and the call is theirs if it matches.
 *
 * @internal
 */
abstract class SharedTokenWebhooks implements WebhookAdapter
{
    public function authenticate(WebhookRequest $request, string $secret): bool
    {
        $given = $request->query['token'] ?? $request->headers['x-webhook-token'] ?? '';

        return $given !== '' && hash_equals($secret, $given);
    }
}
