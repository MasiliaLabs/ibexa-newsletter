<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Settings;

/**
 * What a template of the front office may ask about the newsletter of the site being served (`masilia_newsletter()` in Twig): read-only.
 *
 * @internal
 */
final readonly class FrontView
{
    /**
     * @param bool       $enabled      The newsletter is on for this site: a page that shows a subscribe button checks it
     * @param string     $siteName     The name of the site (the one of the registry of the sites, else the list name)
     * @param string     $listName     What the visitor subscribes to ("the Acme newsletter")
     * @param string     $consentText  What the visitor is told (kept as the proof of consent); empty: the template says its own
     * @param string     $subscribeUrl Where the form is posted (POST, JSON: name, email, consent, website)
     * @param MailTokens $tokens       The colours, font and logo of the site
     */
    public function __construct(
        public bool $enabled,
        public string $siteName,
        public string $listName,
        public string $consentText,
        public string $subscribeUrl,
        public MailTokens $tokens,
    ) {
    }
}
