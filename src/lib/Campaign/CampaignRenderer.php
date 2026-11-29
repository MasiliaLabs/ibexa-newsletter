<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Campaign;

use LogicException;
use Masilia\IbexaNewsletter\Persistence\Entity\Campaign;
use Masilia\IbexaNewsletter\Persistence\Entity\Subscriber;
use Masilia\IbexaNewsletter\Settings\NewsletterSettingsProvider;
use Masilia\IbexaNewsletter\Subscription\Subscriptions;
use Masilia\IbexaNewsletter\Tracking\TrackingLinks;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Environment;

/**
 * Makes the mail of a campaign for a person, in the scope of the siteaccess that the campaign names: its sender, its design, its
 * languages. The template is the campaign's (under the design of the site, else the one of the package); it gets the campaign, the
 * contents made ready, the person and the link that unsubscribes them. A template with the same name ending in `.txt.twig` is the
 * text version; without one the text is made of the HTML.
 *
 * @internal
 */
final readonly class CampaignRenderer
{
    /** What a preview shows in place of the link of a person. */
    public const string PREVIEW_UNSUBSCRIBE = '#unsubscribe-link-of-each-person';

    public function __construct(
        private ScopeRunner $scope,
        private Environment $twig,
        private ContentItems $items,
        private NewsletterSettingsProvider $settings,
        private Subscriptions $subscriptions,
        private UrlGeneratorInterface $urls,
        private ?TrackingLinks $tracking = null,
    ) {
    }

    /** @param Subscriber|null $subscriber Who it is for; null for a preview, which has no personal link */
    public function render(Campaign $campaign, ?Subscriber $subscriber = null): RenderedCampaign
    {
        return $this->scope->run($campaign->getSiteaccess(), fn (): RenderedCampaign => $this->make($campaign, $subscriber));
    }

    private function make(Campaign $campaign, ?Subscriber $subscriber): RenderedCampaign
    {
        $settings = $this->settings->settings();
        if ($settings->fromAddress === null) {
            throw new LogicException(sprintf('The siteaccess "%s" has no address to write from: set masilia_ibexa_newsletter.system.%1$s.from_address.', $campaign->getSiteaccess()));
        }

        $unsubscribeUrl = $subscriber instanceof Subscriber ? $this->unsubscribeUrl($subscriber, $settings->baseUrl, (int) $campaign->getId()) : self::PREVIEW_UNSUBSCRIBE;
        $html = $this->twig->render($this->template($campaign->getTemplate()), [
            'campaign' => $campaign,
            'subject' => $campaign->getSubject(),
            'preheader' => $campaign->getPreheader(),
            'intro_paragraphs' => self::paragraphs($campaign->getIntro()),
            'items' => $this->items->for($campaign),
            'subscriber' => $subscriber,
            'list_name' => $settings->listName,
            'unsubscribe_url' => $unsubscribeUrl,
        ]);

        $text = $this->text($campaign->getTemplate(), $html, $unsubscribeUrl);
        // Counted only when the site allows it, the campaign asks for it, and the mail is a real one (a preview or a test is not counted).
        if ($subscriber instanceof Subscriber && $subscriber->getId() !== null && $campaign->isTracking() && $settings->tracking && $this->tracking instanceof TrackingLinks) {
            $html = $this->tracking->decorate($html, (int) $campaign->getId(), $subscriber->getId(), $settings->baseUrl ?? $this->origin(), [explode('?', $unsubscribeUrl)[0]]);
        }

        return new RenderedCampaign($campaign->getSubject(), $html, $text, $settings->fromAddress, $unsubscribeUrl);
    }

    /** The address of the site as the router knows it: the scheme and the host (used when the site has no `base_url`). */
    private function origin(): string
    {
        $context = $this->urls->getContext();

        return $context->getScheme().'://'.$context->getHost();
    }

    private function unsubscribeUrl(Subscriber $subscriber, ?string $baseUrl, int $campaignId): string
    {
        $token = $this->subscriptions->unsubscribeToken($subscriber);
        $parameters = ['token' => $token, 'c' => $campaignId];
        if ($baseUrl === null) {
            return $this->urls->generate('masilia_ibexa_newsletter_unsubscribe', $parameters, UrlGeneratorInterface::ABSOLUTE_URL);
        }

        // The path of the route, on the address of the site (with its language prefix): a worker has no request to take them from.
        return $baseUrl.$this->urls->generate('masilia_ibexa_newsletter_unsubscribe', $parameters, UrlGeneratorInterface::ABSOLUTE_PATH);
    }

    /** The template of the design of the site, else the one of the package. */
    private function template(string $name): string
    {
        $name = ltrim($name, '/');

        return $this->twig->resolveTemplate(['@ibexadesign/'.$name, '@MasiliaIbexaNewsletter/'.$name])->getTemplateName();
    }

    private function text(string $template, string $html, string $unsubscribeUrl): string
    {
        $name = ltrim($template, '/');
        $textName = preg_replace('/\.html\.twig$/', '.txt.twig', $name);
        if ($textName !== null && $textName !== $name && $this->twig->getLoader()->exists('@ibexadesign/'.$textName)) {
            return trim($this->twig->render('@ibexadesign/'.$textName, ['unsubscribe_url' => $unsubscribeUrl]));
        }

        return HtmlToText::convert($html);
    }

    /** @return list<string> The paragraphs of a plain text (a blank line between them) */
    public static function paragraphs(?string $text): array
    {
        if ($text === null || trim($text) === '') {
            return [];
        }

        $parts = preg_split('/\R{2,}/', trim($text));

        return $parts === false ? [] : array_values(array_filter(array_map(trim(...), $parts), static fn (string $p): bool => $p !== ''));
    }
}
