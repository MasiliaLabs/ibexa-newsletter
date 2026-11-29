<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Subscription;

use LogicException;
use Masilia\IbexaNewsletter\Persistence\Entity\Subscriber;
use Masilia\IbexaNewsletter\Settings\NewsletterSettings;
use Masilia\IbexaNewsletter\Settings\NewsletterSettingsProvider;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Twig\Environment;

/**
 * The mail that asks a subscriber to confirm: the theme's template, with the link to confirm.
 *
 * @internal
 */
final readonly class SubscriptionMailer
{
    public function __construct(
        private MailerInterface $mailer,
        private Environment $twig,
        private NewsletterSettingsProvider $provider,
    ) {
    }

    public function sendConfirmation(Subscriber $subscriber, string $confirmUrl): void
    {
        if ($this->settings()->fromAddress === null) {
            throw new LogicException('The newsletter has no address to write from: set masilia_ibexa_newsletter.system.<scope>.from_address.');
        }

        $this->mailer->send((new Email())
            ->from(new Address($this->settings()->fromAddress))
            ->to(new Address($subscriber->getEmail()))
            ->subject($this->settings()->subject)
            ->html($this->twig->render('@ibexadesign/'.ltrim($this->settings()->confirmationTemplate, '/'), [
                'subscriber' => $subscriber,
                'confirmUrl' => $confirmUrl,
            ])));
    }

    private function settings(): NewsletterSettings
    {
        return $this->provider->settings();
    }
}
