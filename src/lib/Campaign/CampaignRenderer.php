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
 * languages. The template is always `emails/newsletter/campaign.html.twig`, found through the design engine (a design overrides it by that path); it gets the campaign, the
 * contents made ready, the person and the link that unsubscribes them. A template with the same name ending in `.txt.twig` is the
 * text version; without one the text is made of the HTML.
 *
 * @internal
 */
final readonly class CampaignRenderer
{
    /** The mail of a campaign, under the design engine: a design overrides it by writing this path in its theme. */
    public const string TEMPLATE = 'emails/newsletter/campaign.html.twig';

    /** Its text version, when there is one; without it the text is made of the HTML. */
    public const string TEXT_TEMPLATE = 'emails/newsletter/campaign.txt.twig';

    /** What a preview shows in place of the link of a person. */
    public const string PREVIEW_UNSUBSCRIBE = '#unsubscribe-link-of-each-person';

    public function __construct(
        private ScopeRunner $scope,
        private Environment $twig,
        private ContentItems $items,
        private NewsletterSettingsProvider $settings,
        private Subscriptions $subscriptions,
        private UrlGeneratorInterface $urls,
        private SiteBase $sites,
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

        $unsubscribeUrl = $subscriber instanceof Subscriber ? $this->unsubscribeUrl($subscriber, $campaign->getSiteaccess(), (int) $campaign->getId()) : self::PREVIEW_UNSUBSCRIBE;
        $html = $this->twig->render($this->template(), [
            'campaign' => $campaign,
            'subject' => $campaign->getSubject(),
            'preheader' => $campaign->getPreheader(),
            'intro_paragraphs' => self::paragraphs($campaign->getIntro()),
            'items' => $this->items->for($campaign),
            'subscriber' => $subscriber,
            'list_name' => $settings->listName,
            'unsubscribe_url' => $unsubscribeUrl,
            'tokens' => $settings->mailTokens,
        ]);

        $text = $this->text($html, $unsubscribeUrl);
        // Counted only when the site allows it, the campaign asks for it, and the mail is a real one (a preview or a test is not counted).
        if ($subscriber instanceof Subscriber && $subscriber->getId() !== null && $campaign->isTracking() && $settings->tracking && $this->tracking instanceof TrackingLinks) {
            $html = $this->tracking->decorate($html, (int) $campaign->getId(), $subscriber->getId(), $this->sites->for($campaign->getSiteaccess()), [explode('?', $unsubscribeUrl)[0]]);
        }

        return new RenderedCampaign($campaign->getSubject(), $html, $text, $settings->fromAddress, $unsubscribeUrl);
    }

    /** The link that leaves the list, on the site of the campaign (its host and prefix, as Ibexa resolves them for the siteaccess). */
    private function unsubscribeUrl(Subscriber $subscriber, string $siteaccess, int $campaignId): string
    {
        return $this->urls->generate('masilia_ibexa_newsletter_unsubscribe', ['token' => $this->subscriptions->unsubscribeToken($subscriber), 'c' => $campaignId, 'siteaccess' => $siteaccess], UrlGeneratorInterface::ABSOLUTE_URL);
    }

    /** The template through the design engine: the design of the site first, then its fallbacks, down to the `standard` theme where the package puts its own. */
    private function template(): string
    {
        return $this->twig->load('@ibexadesign/'.self::TEMPLATE)->getTemplateName();
    }

    private function text(string $html, string $unsubscribeUrl): string
    {
        if ($this->twig->getLoader()->exists('@ibexadesign/'.self::TEXT_TEMPLATE)) {
            return trim($this->twig->render('@ibexadesign/'.self::TEXT_TEMPLATE, ['unsubscribe_url' => $unsubscribeUrl]));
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
