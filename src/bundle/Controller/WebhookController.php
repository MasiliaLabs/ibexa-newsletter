<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaNewsletter\Controller;

use Masilia\IbexaNewsletter\Deliverability\DeliverabilityHandler;
use Masilia\IbexaNewsletter\Deliverability\DeliverabilitySettings;
use Masilia\IbexaNewsletter\Deliverability\WebhookAdapter;
use Masilia\IbexaNewsletter\Deliverability\WebhookRequest;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Where a mail provider tells the newsletter about bounces and complaints. Off (404) until a secret is set; a call that does not prove it
 * knows the secret is refused (401) before its body is read.
 *
 * @internal
 */
final readonly class WebhookController
{
    /** @param iterable<WebhookAdapter> $adapters */
    public function __construct(
        #[AutowireIterator('masilia.newsletter.webhook')]
        private iterable $adapters,
        private DeliverabilitySettings $settings,
        private DeliverabilityHandler $handler,
    ) {
    }

    #[Route('/newsletter/webhook/{provider}', name: 'masilia_ibexa_newsletter_webhook', requirements: ['provider' => '[a-z]+'], methods: ['POST'])]
    public function __invoke(Request $request, string $provider): Response
    {
        $adapter = $this->settings->webhookSecret === '' ? null : $this->adapter($provider);
        if (!$adapter instanceof WebhookAdapter) {
            return new JsonResponse(null, Response::HTTP_NOT_FOUND);
        }
        $call = new WebhookRequest($request->getContent(), self::headers($request), self::query($request));
        if (!$adapter->authenticate($call, $this->settings->webhookSecret)) {
            return new JsonResponse(['error' => 'unauthorized'], Response::HTTP_UNAUTHORIZED);
        }
        $events = $adapter->events($call);
        if ($events === null) {
            return new JsonResponse(['error' => 'unreadable'], Response::HTTP_BAD_REQUEST);
        }

        return new JsonResponse(['events' => count($events), 'refused' => $this->handler->apply($events)], Response::HTTP_ACCEPTED);
    }

    private function adapter(string $name): ?WebhookAdapter
    {
        foreach ($this->adapters as $adapter) {
            if ($adapter->name() === $name) {
                return $adapter;
            }
        }

        return null;
    }

    /** @return array<string, string> */
    private static function headers(Request $request): array
    {
        $headers = [];
        foreach ($request->headers->all() as $name => $values) {
            $headers[strtolower($name)] = $values[0] ?? '';
        }

        return $headers;
    }

    /** @return array<string, string> */
    private static function query(Request $request): array
    {
        return array_filter($request->query->all(), is_string(...));
    }
}
