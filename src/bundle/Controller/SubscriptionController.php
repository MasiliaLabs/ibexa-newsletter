<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaNewsletter\Controller;

use JsonException;
use Masilia\IbexaNewsletter\RateLimit\RequestRateLimits;
use Masilia\IbexaNewsletter\Settings\NewsletterSettings;
use Masilia\IbexaNewsletter\Settings\NewsletterSettingsProvider;
use Masilia\IbexaNewsletter\Subscription\SubscriptionContext;
use Masilia\IbexaNewsletter\Subscription\SubscriptionResult;
use Masilia\IbexaNewsletter\Subscription\Subscriptions;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Throwable;
use Twig\Environment;

/**
 * The newsletter: the endpoint the subscribe forms of the themes post to, and the pages of the links of the mails.
 *
 * @internal
 */
final readonly class SubscriptionController
{
    /** The page shown after a click on a link of a mail (`status`: success|info|error, `title`, `message`), through the design engine. */
    public const string STATUS_TEMPLATE = 'emails/subscription_status.html.twig';

    /** The page that asks to confirm a departure (`title`, `message`, `button`), through the design engine. */
    public const string UNSUBSCRIBE_TEMPLATE = 'emails/unsubscribe_confirm.html.twig';

    public function __construct(
        private Subscriptions $subscriptions,
        private NewsletterSettingsProvider $provider,
        private Environment $twig,
        private LoggerInterface $logger,
        private RequestRateLimits $limits = new RequestRateLimits(),
    ) {
    }

    #[Route('/api/subscribe', name: 'masilia_ibexa_newsletter_subscribe', methods: ['POST'])]
    public function subscribe(Request $request): JsonResponse
    {
        $this->assertEnabled();
        if (($wait = $this->limits->check('subscribe', $request)) !== null) {
            return new JsonResponse(['success' => false, 'message' => 'Too many requests. Please try again later.'], Response::HTTP_TOO_MANY_REQUESTS, ['Retry-After' => (string) $wait]);
        }

        try {
            $data = json_decode($request->getContent(), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            $data = null;
        }
        if (!is_array($data) || $data === []) {
            return new JsonResponse(['success' => false, 'message' => 'Invalid request data.'], Response::HTTP_BAD_REQUEST);
        }

        try {
            $result = $this->subscriptions->subscribe($data, new SubscriptionContext($request->getClientIp()));
        } catch (Throwable $e) {
            $this->logger->error('Subscription failed: {message}', ['message' => $e->getMessage(), 'exception' => $e]);

            return new JsonResponse(['success' => false, 'message' => 'An error occurred. Please try again later.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }

        return new JsonResponse(['success' => $result->success, 'message' => $result->message], $result->status);
    }

    #[Route('/subscription/confirm/{token}', name: 'masilia_ibexa_newsletter_confirm', methods: ['GET'])]
    public function confirm(string $token): Response
    {
        $this->assertEnabled();
        $result = $this->subscriptions->confirm($token);

        return $this->page($result, $result->success ? 'Subscription Confirmed!' : 'Invalid Link');
    }

    /**
     * The link of the mails. It only asks "do you want to unsubscribe?": something that opens a link by itself (a mail scanner, a
     * preview) must not unsubscribe anyone, so the change is made by the POST below, from the button of that page.
     */
    #[Route('/subscription/unsubscribe/{token}', name: 'masilia_ibexa_newsletter_unsubscribe', methods: ['GET'])]
    public function confirmUnsubscribe(string $token): Response
    {
        $this->assertEnabled();
        if (!$this->subscriptions->canUnsubscribe($token)) {
            return $this->page($this->subscriptions->unsubscribe($token), 'Invalid Link', 'info');
        }

        // Through the design engine: a theme that wants its own page writes emails/unsubscribe_confirm.html.twig, else the `standard` theme's (the package's) is shown.
        return new Response($this->twig->render('@ibexadesign/'.self::UNSUBSCRIBE_TEMPLATE, [
            'title' => 'Unsubscribe',
            'message' => sprintf('Do you want to stop receiving %s?', $this->settings()->listName),
            'button' => 'Yes, unsubscribe me',
            'tokens' => $this->settings()->mailTokens,
        ]));
    }

    #[Route('/subscription/unsubscribe/{token}', name: 'masilia_ibexa_newsletter_unsubscribe_confirmed', methods: ['POST'])]
    public function unsubscribe(string $token, ?Request $request = null): Response
    {
        $this->assertEnabled();
        $campaign = $request?->query->getInt('c') ?? 0;
        $result = $this->subscriptions->unsubscribe($token, $campaign > 0 ? $campaign : null);

        return $this->page($result, $result->success ? 'Unsubscribed' : 'Invalid Link', 'info');
    }

    private function page(SubscriptionResult $result, string $title, string $successStatus = 'success'): Response
    {
        return new Response($this->twig->render('@ibexadesign/'.self::STATUS_TEMPLATE, [
            'status' => $result->success ? $successStatus : 'error',
            'title' => $title,
            'message' => $result->message,
            'tokens' => $this->settings()->mailTokens,
        ]), $result->status);
    }

    private function settings(): NewsletterSettings
    {
        return $this->provider->settings();
    }

    /** The routes exist for every site once one turns the newsletter on: the others answer as if there were none. */
    private function assertEnabled(): void
    {
        if (!$this->provider->enabled()) {
            throw new NotFoundHttpException();
        }
    }
}
