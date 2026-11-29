<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Campaign;

use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * The base of a site from the router of Ibexa: a route of the package is generated for the siteaccess (the router switches to its host and
 * prefix, with or without a request), and the path of the route is taken off.
 *
 * @internal
 */
final readonly class RouterSiteBase implements SiteBase
{
    private const string ROUTE = 'masilia_ibexa_newsletter_subscribe';

    /** The path of that route, without the prefix of the site. */
    private const string PATH = '/api/subscribe';

    public function __construct(private UrlGeneratorInterface $urls)
    {
    }

    public function for(string $siteaccess): string
    {
        $url = $this->urls->generate(self::ROUTE, ['siteaccess' => $siteaccess], UrlGeneratorInterface::ABSOLUTE_URL);

        return str_ends_with($url, self::PATH) ? substr($url, 0, -strlen(self::PATH)) : rtrim($url, '/');
    }
}
