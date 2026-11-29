<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Deliverability;

/**
 * What a provider sent to the webhook: the body as it came, the headers (names in lower case) and the query.
 *
 * @internal
 */
final readonly class WebhookRequest
{
    /**
     * @param array<string, string> $headers
     * @param array<string, string> $query
     */
    public function __construct(
        public string $body,
        public array $headers = [],
        public array $query = [],
    ) {
    }

    /** @return array<mixed>|null The body as JSON, or null if it is not */
    public function json(): ?array
    {
        $data = json_decode($this->body, true);

        return is_array($data) ? $data : null;
    }
}
