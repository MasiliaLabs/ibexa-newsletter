<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Subscription;

use Masilia\IbexaNewsletter\Persistence\ConsentStore;
use Masilia\IbexaNewsletter\Persistence\Entity\Subscriber;
use Masilia\IbexaNewsletter\Persistence\EventStore;
use Masilia\IbexaNewsletter\Persistence\ListStore;
use Masilia\IbexaNewsletter\Persistence\SubscriberStore;
use Masilia\IbexaNewsletter\Privacy\IpAnonymizer;
use Masilia\IbexaNewsletter\Settings\NewsletterSettings;
use Masilia\IbexaNewsletter\Settings\NewsletterSettingsProvider;
use Psr\Log\LoggerInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Subscribing to the newsletter: a visitor gives an email address (and a name), gets a mail with a link, and is a subscriber
 * once the link is followed (double opt-in). The same link family unsubscribes.
 *
 * @internal
 */
final readonly class Subscriptions
{
    public function __construct(
        private SubscriberStore $store,
        private SubscriptionMailer $mailer,
        private UrlGeneratorInterface $urls,
        private NewsletterSettingsProvider $provider,
        private LoggerInterface $logger,
        private ?ConsentStore $consents = null,
        private ?ListStore $lists = null,
        private ?EventStore $events = null,
    ) {
    }

    /**
     * @param array<string, mixed> $data The body of the request: email, name and `website`, a field that humans leave empty
     */
    public function subscribe(array $data, ?SubscriptionContext $context = null): SubscriptionResult
    {
        $email = trim((string) ($data['email'] ?? ''));
        $name = trim((string) ($data['name'] ?? ''));

        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return new SubscriptionResult(false, 'Please provide a valid email address.', 422);
        }
        // The honeypot: a robot fills in every field. It is told it worked and nothing is kept.
        if (isset($data['website']) && $data['website'] !== '' && $data['website'] !== '0') {
            return new SubscriptionResult(true, 'Thank you for subscribing!');
        }

        $subscriber = $this->store->byEmail($email, $this->settings()->listId);
        if ($subscriber === null) {
            $subscriber = (new Subscriber())->setEmail($email)->setListId($this->settings()->listId)->setName($name !== '' ? $name : null)->setSource($context->source ?? 'form');
            $subscriber->generateConfirmationToken();
            $this->store->add($subscriber);
            $this->lists?->ensure($subscriber->getListId(), $this->settings()->listName);
            $this->recordConsent($subscriber, $context);
            $this->sendConfirmation($subscriber);
            $this->logger->info('New subscriber registered');

            return new SubscriptionResult(true, 'Thank you! Please check your email to confirm your subscription.');
        }

        // An address that bounced or complained is never written to again: the visitor is not told (nothing says which addresses are known).
        if ($subscriber->getStatus() === SubscriberStatus::Rejected) {
            return new SubscriptionResult(true, 'Thank you! Please check your email to confirm your subscription.');
        }

        if ($subscriber->isConfirmed() && $subscriber->isActive()) {
            return new SubscriptionResult(false, 'This email is already subscribed.', 409);
        }

        if (!$subscriber->isConfirmed()) {
            $subscriber->generateConfirmationToken();
            if ($name !== '') {
                $subscriber->setName($name);
            }
            $this->store->save();
            $this->sendConfirmation($subscriber);

            return new SubscriptionResult(true, 'A confirmation email has been re-sent. Please check your inbox.');
        }

        // Confirmed once, unsubscribed since: it must be confirmed again.
        $subscriber->resubscribe();
        $subscriber->generateConfirmationToken();
        $this->store->save();
        $this->recordConsent($subscriber, $context);
        $this->sendConfirmation($subscriber);

        return new SubscriptionResult(true, 'Welcome back! A confirmation email has been sent.');
    }

    /** The result of a click on the link of the confirmation mail: [title, message, status type, HTTP status]. */
    public function confirm(string $token): SubscriptionResult
    {
        $subscriber = $token === '' ? null : $this->store->byToken($token, $this->settings()->listId);
        if ($subscriber === null) {
            return new SubscriptionResult(false, 'This confirmation link is invalid or has already been used.', 404);
        }

        $subscriber->setConfirmed(true);
        $subscriber->setIsActive(true);
        $subscriber->setConfirmationToken(null);
        $this->store->save();
        $this->logger->info('Subscriber confirmed');

        return new SubscriptionResult(true, sprintf('Thank you, %s! You are now subscribed to %s.', $subscriber->getName() === '' ? 'subscriber' : $subscriber->getName(), $this->settings()->listName));
    }

    /** Whether the link of an unsubscribe belongs to a subscriber: it changes nothing, it is what the confirmation page asks first. */
    public function canUnsubscribe(string $token): bool
    {
        return $token !== '' && $this->store->byToken($token, $this->settings()->listId) !== null;
    }

    /** @param int|null $campaignId The campaign whose mail the link was in (so that the dashboard can say who left from which) */
    public function unsubscribe(string $token, ?int $campaignId = null): SubscriptionResult
    {
        $subscriber = $token === '' ? null : $this->store->byToken($token, $this->settings()->listId);
        if ($subscriber === null) {
            return new SubscriptionResult(false, 'This unsubscribe link is invalid or has already been used.', 404);
        }

        $subscriber->unsubscribe();
        $this->store->save();
        if ($campaignId !== null && $subscriber->getId() !== null) {
            $this->events?->record(\Masilia\IbexaNewsletter\Tracking\EventType::Unsubscribe, $campaignId, $subscriber->getId());
        }
        $this->logger->info('Subscriber unsubscribed');

        return new SubscriptionResult(true, "You have been successfully unsubscribed. We're sorry to see you go.");
    }

    /** The link a mail to a subscriber puts at its end to unsubscribe (a token is made when the subscriber has none). */
    public function unsubscribeUrl(Subscriber $subscriber): string
    {
        return $this->urls->generate('masilia_ibexa_newsletter_unsubscribe', ['token' => $this->unsubscribeToken($subscriber)], UrlGeneratorInterface::ABSOLUTE_URL);
    }

    /** The token of the link that unsubscribes a person (made, and kept, when they have none). */
    public function unsubscribeToken(Subscriber $subscriber): string
    {
        if ($subscriber->getConfirmationToken() === null) {
            $subscriber->generateConfirmationToken();
            $this->store->save();
        }

        return (string) $subscriber->getConfirmationToken();
    }

    /** The confirmation mail, again, to a subscriber that has not confirmed: a new link (the old one stops working). */
    public function resendConfirmation(Subscriber $subscriber): void
    {
        $subscriber->generateConfirmationToken();
        $this->store->save();
        $this->sendConfirmation($subscriber);
    }

    /** The person agreed, now: what they were told and from where is kept, as the proof. */
    private function recordConsent(Subscriber $subscriber, ?SubscriptionContext $context): void
    {
        $this->consents?->record($subscriber, $this->settings()->consentText, $this->settings()->consentVersion, IpAnonymizer::anonymize($context?->ip), $context->source ?? 'form');
    }

    private function sendConfirmation(Subscriber $subscriber): void
    {
        $this->mailer->sendConfirmation($subscriber, $this->urls->generate('masilia_ibexa_newsletter_confirm', ['token' => $subscriber->getConfirmationToken()], UrlGeneratorInterface::ABSOLUTE_URL));
    }

    private function settings(): NewsletterSettings
    {
        return $this->provider->settings();
    }
}
