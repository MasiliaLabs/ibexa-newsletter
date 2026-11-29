<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Tests\Support;

use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\RequestContext;

/**
 * A router that does what Ibexa's does for the parameter `siteaccess`: the address starts with the host and the prefix of that site.
 * Routes of the newsletter only; the unsubscribe link carries its token and campaign.
 */
final class SiteAwareUrls implements UrlGeneratorInterface
{
    /** @var array<string, string> The base of each siteaccess */
    public const array SITES = ['site' => 'https://acme.test', 'site_fr' => 'https://acme.test/fr', 'africa' => 'https://africa.test'];

    public function generate(string $name, array $parameters = [], int $referenceType = self::ABSOLUTE_PATH): string
    {
        $base = self::SITES[$parameters['siteaccess'] ?? 'site'] ?? 'https://unknown.test';
        $path = match ($name) {
            'masilia_ibexa_newsletter_subscribe' => '/api/subscribe',
            'masilia_ibexa_newsletter_unsubscribe' => '/subscription/unsubscribe/'.$parameters['token'].(isset($parameters['c']) ? '?c='.$parameters['c'] : ''),
            'masilia_ibexa_newsletter_confirm' => '/subscription/confirm/'.($parameters['token'] ?? ''),
            default => '/'.$name,
        };

        return $referenceType === self::ABSOLUTE_URL || isset($parameters['siteaccess']) ? $base.$path : $path;
    }

    public function setContext(RequestContext $context): void
    {
    }

    public function getContext(): RequestContext
    {
        return new RequestContext();
    }
}
