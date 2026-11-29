<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Campaign;

/**
 * One content of a campaign, as the template gets it: ready to show (a title, a few words, an image, a link), and the Ibexa content
 * itself for a theme that wants more of it.
 *
 * @internal
 */
final readonly class ContentItem
{
    /**
     * @param object      $content The Ibexa content (`Ibexa\Contracts\Core\Repository\Values\Content\Content`)
     * @param string      $summary Plain text, a few words
     * @param string|null $image   The address of the image, absolute
     */
    public function __construct(
        public int $id,
        public string $title,
        public string $summary,
        public ?string $image,
        public string $url,
        public object $content,
    ) {
    }
}
