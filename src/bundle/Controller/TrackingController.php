<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaNewsletter\Controller;

use Masilia\IbexaNewsletter\Persistence\EventStore;
use Masilia\IbexaNewsletter\Tracking\EventType;
use Masilia\IbexaNewsletter\Tracking\TrackingSigner;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Throwable;

/**
 * What the mails of a campaign that is measured call: the 1-pixel image (an opening) and the redirect (a click). Both need a token that
 * this application signed; anything else is a 404, and the redirect goes to http(s) addresses only.
 *
 * @internal
 */
final readonly class TrackingController
{
    /** A transparent 1x1 GIF. */
    private const string PIXEL = "\x47\x49\x46\x38\x39\x61\x01\x00\x01\x00\x80\x00\x00\x00\x00\x00\xff\xff\xff\x21\xf9\x04\x01\x00\x00\x00\x00\x2c\x00\x00\x00\x00\x01\x00\x01\x00\x00\x02\x01\x44\x00\x3b";

    public function __construct(
        private TrackingSigner $signer,
        private EventStore $events,
        private LoggerInterface $logger,
    ) {
    }

    #[Route('/newsletter/open/{token}.gif', name: 'masilia_ibexa_newsletter_track_open', requirements: ['token' => '[A-Za-z0-9_.\-]+'], methods: ['GET'])]
    public function open(string $token): Response
    {
        $payload = $this->signer->verify($token);
        if ($payload === null || !is_int($payload['c'] ?? null) || !is_int($payload['s'] ?? null)) {
            return new Response('', Response::HTTP_NOT_FOUND);
        }
        $this->record(EventType::Open, $payload['c'], $payload['s'], null);

        return new Response(self::PIXEL, Response::HTTP_OK, ['Content-Type' => 'image/gif', 'Cache-Control' => 'no-store, max-age=0']);
    }

    #[Route('/newsletter/click/{token}', name: 'masilia_ibexa_newsletter_track_click', requirements: ['token' => '[A-Za-z0-9_.\-]+'], methods: ['GET'])]
    public function click(string $token): Response
    {
        $payload = $this->signer->verify($token);
        $url = $payload['u'] ?? null;
        if ($payload === null || !is_int($payload['c'] ?? null) || !is_int($payload['s'] ?? null) || !is_string($url) || preg_match('#^https?://#i', $url) !== 1) {
            return new Response('', Response::HTTP_NOT_FOUND);
        }
        $this->record(EventType::Click, $payload['c'], $payload['s'], $url);

        return new RedirectResponse($url, Response::HTTP_FOUND, ['Cache-Control' => 'no-store']);
    }

    /** A click is followed even when it cannot be counted. */
    private function record(EventType $type, int $campaign, int $subscriber, ?string $url): void
    {
        try {
            $this->events->record($type, $campaign, $subscriber, $url);
        } catch (Throwable $e) {
            $this->logger->warning('A {type} of a newsletter mail could not be counted: {message}', ['type' => $type->value, 'message' => $e->getMessage()]);
        }
    }
}
