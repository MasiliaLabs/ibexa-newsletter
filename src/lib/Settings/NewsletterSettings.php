<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Settings;

/**
 * What the newsletter says in its mails and on its pages, and from where it writes.
 *
 * @internal
 */
final readonly class NewsletterSettings
{
    /**
     * @param string|null $fromAddress          The address the confirmation mail is sent from
     * @param string      $subject              The subject of the confirmation mail
     * @param string      $listName             What the visitor subscribed to ("the Acme newsletter"), in the confirmation page
     * @param string      $confirmationTemplate The confirmation mail, relative to the templates of the theme
     * @param string      $statusTemplate       The page shown after a click on a link of the mail
     * @param string      $listId               The list of subscribers: the sites that give the same one share them
     * @param string      $consentText          What a visitor is told when they subscribe (kept as the proof of their consent)
     * @param string      $consentVersion       The version of that text: change it when the text changes
     * @param string|null $baseUrl              The address of the site that the links of a campaign start from (a worker has no request to take it from), with its language prefix if it has one
     * @param string      $summaryFields        The fields (comma separated) whose first filled one is the summary of a content in a campaign
     * @param string      $imageFields          The fields (comma separated) whose first filled one is the image of a content in a campaign
     * @param bool        $tracking             Openings and clicks may be counted (a campaign must ask for it too): the site says that the people were told
     * @param string      $imageVariation       The image variation used for it
     */
    public function __construct(
        public ?string $fromAddress = null,
        public string $subject = 'Confirm your subscription',
        public string $listName = 'our newsletter',
        public string $confirmationTemplate = 'emails/subscription_confirmation.html.twig',
        public string $statusTemplate = 'emails/subscription_status.html.twig',
        public string $listId = 'default',
        public string $consentText = '',
        public string $consentVersion = '1',
        public ?string $baseUrl = null,
        public string $summaryFields = 'summary,intro,description,excerpt,teaser,abstract',
        public string $imageFields = 'image,thumbnail,picture,cover',
        public string $imageVariation = 'medium',
        public bool $tracking = false,
    ) {
    }

    /**
     * @param array<string, mixed> $newsletter The "newsletter" node of the bundle configuration
     */
    public static function fromSettings(array $newsletter): self
    {
        $d = new self();

        return new self(
            fromAddress: isset($newsletter['from_address']) && $newsletter['from_address'] !== '' ? (string) $newsletter['from_address'] : null,
            subject: (string) ($newsletter['subject'] ?? $d->subject),
            listName: (string) ($newsletter['list_name'] ?? $d->listName),
            confirmationTemplate: (string) ($newsletter['confirmation_template'] ?? $d->confirmationTemplate),
            statusTemplate: (string) ($newsletter['status_template'] ?? $d->statusTemplate),
            listId: (string) ($newsletter['list_id'] ?? $d->listId),
            consentText: (string) ($newsletter['consent_text'] ?? $d->consentText),
            consentVersion: (string) ($newsletter['consent_version'] ?? $d->consentVersion),
            baseUrl: isset($newsletter['base_url']) && $newsletter['base_url'] !== '' ? (string) $newsletter['base_url'] : null,
            summaryFields: (string) ($newsletter['summary_fields'] ?? $d->summaryFields),
            imageFields: (string) ($newsletter['image_fields'] ?? $d->imageFields),
            imageVariation: (string) ($newsletter['image_variation'] ?? $d->imageVariation),
            tracking: (bool) ($newsletter['tracking'] ?? $d->tracking),
        );
    }
}
