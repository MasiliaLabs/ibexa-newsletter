<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Tracking;

/**
 * The links of the tracking carry what they need (the campaign, the person, the address to go to) in the link itself, signed: a link
 * that was not made here is refused, so the redirect cannot be used to send people anywhere. The key is the secret of the application:
 * changing it makes the links of mails already sent stop working.
 *
 * @internal
 */
final readonly class TrackingSigner
{
    public function __construct(private string $secret)
    {
    }

    /** @param array<string, int|string> $payload */
    public function sign(array $payload): string
    {
        $body = rtrim(strtr(base64_encode((string) json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)), '+/', '-_'), '=');

        return $body.'.'.$this->mac($body);
    }

    /** @return array<string, mixed>|null What was signed, or null for anything else */
    public function verify(string $token): ?array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 2 || !hash_equals($this->mac($parts[0]), $parts[1])) {
            return null;
        }
        $payload = json_decode((string) base64_decode(strtr($parts[0], '-_', '+/'), true), true);

        return is_array($payload) ? $payload : null;
    }

    private function mac(string $body): string
    {
        return rtrim(strtr(base64_encode(hash_hmac('sha256', $body, $this->secret, true)), '+/', '-_'), '=');
    }
}
