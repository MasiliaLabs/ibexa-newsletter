<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Tracking;

/**
 * Makes the HTML of a mail measurable: every link to a site goes through the redirect (which notes the click and goes on), and a
 * 1-pixel image at the end notes the opening. The link that leaves the list is left alone, and so is anything that is not http(s).
 * A mail client that loads images by itself (a privacy proxy) counts as an opening: the number is an upper bound.
 *
 * @internal
 */
final readonly class TrackingLinks
{
    public function __construct(private TrackingSigner $signer)
    {
    }

    /**
     * @param string       $base   Where the routes of the tracking are: the address of the site
     * @param list<string> $except Addresses that are not rewritten (the one that unsubscribes)
     */
    public function decorate(string $html, int $campaignId, int $subscriberId, string $base, array $except = []): string
    {
        $rewritten = preg_replace_callback('#(<a\b[^>]*?\bhref\s*=\s*)(["\'])(https?://[^"\']+)\2#i', function (array $m) use ($campaignId, $subscriberId, $base, $except): string {
            $url = html_entity_decode($m[3], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            foreach ($except as $skip) {
                if ($skip !== '' && str_starts_with($url, $skip)) {
                    return $m[0];
                }
            }
            $token = $this->signer->sign(['c' => $campaignId, 's' => $subscriberId, 'u' => $url]);

            return $m[1].$m[2].$base.'/newsletter/click/'.$token.$m[2];
        }, $html);
        $html = $rewritten ?? $html;

        $pixel = '<img src="'.$base.'/newsletter/open/'.$this->signer->sign(['c' => $campaignId, 's' => $subscriberId]).'.gif" width="1" height="1" alt="" style="display:block;border:0;width:1px;height:1px;">';
        $count = 0;
        $withPixel = preg_replace('#</body>#i', $pixel.'</body>', $html, 1, $count);

        return $count === 1 && $withPixel !== null ? $withPixel : $html.$pixel;
    }
}
