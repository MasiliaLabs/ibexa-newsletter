<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaNewsletter\Twig;

use Masilia\IbexaNewsletter\Settings\FrontView;
use Masilia\IbexaNewsletter\Settings\NewsletterSettingsProvider;
use Symfony\Component\Routing\Exception\RouteNotFoundException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * `masilia_newsletter()`: the newsletter of the site being served, for the templates of the front office (the subscribe window asks it
 * whether to show itself, what the visitor is told and where the form goes, and wears the colours of the site).
 *
 * @internal
 */
final class NewsletterExtension extends AbstractExtension
{
    public function __construct(
        private readonly NewsletterSettingsProvider $settings,
        private readonly UrlGeneratorInterface $urls,
    ) {
    }

    public function getFunctions(): array
    {
        return [new TwigFunction('masilia_newsletter', $this->newsletter(...))];
    }

    public function newsletter(): FrontView
    {
        $settings = $this->settings->settings();
        try {
            $subscribeUrl = $this->urls->generate('masilia_ibexa_newsletter_subscribe');
        } catch (RouteNotFoundException) {
            // A project that did not import the public routes: the mails and pages do not need the address, and the window is off.
            $subscribeUrl = '';
        }

        return new FrontView(
            enabled: $this->settings->enabled(),
            siteName: $this->settings->siteName() ?? $settings->listName,
            listName: $settings->listName,
            consentText: $settings->consentText,
            subscribeUrl: $subscribeUrl,
            tokens: $settings->mailTokens,
        );
    }
}
