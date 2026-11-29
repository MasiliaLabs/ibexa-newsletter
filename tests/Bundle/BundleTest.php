<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Tests\Bundle;

use Masilia\Bundle\IbexaNewsletter\MasiliaIbexaNewsletterBundle;
use Masilia\Contracts\IbexaNewsletter\Subscribers;
use Masilia\IbexaNewsletter\RateLimit\RequestRateLimits;
use Masilia\IbexaNewsletter\Settings\NewsletterSettingsProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;

final class BundleTest extends TestCase
{
    public function testTheExtensionIsNamedAfterTheBundleAndGivesTheServicesOfTheNewsletter(): void
    {
        $extension = (new MasiliaIbexaNewsletterBundle())->getContainerExtension();

        self::assertNotNull($extension);
        self::assertSame('masilia_ibexa_newsletter', $extension->getAlias());

        $container = new ContainerBuilder();
        $container->setParameter('ibexa.site_access.list', ['site']);
        $container->setParameter('ibexa.site_access.groups', []);
        $container->setParameter('ibexa.site_access.config', ['default' => []]);
        $extension->load([], $container);

        self::assertTrue($container->hasDefinition(NewsletterSettingsProvider::class));
        self::assertTrue($container->hasDefinition(RequestRateLimits::class));
        self::assertTrue($container->hasAlias(Subscribers::class), 'the subscribers are given through the contract');
    }
}
