<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Tests\Bundle;

use Masilia\Bundle\IbexaNewsletter\MasiliaIbexaNewsletterBundle;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;

final class BundleTest extends TestCase
{
    public function testTheExtensionLoadsItsServicesUnderTheNameOfTheBundle(): void
    {
        $bundle = new MasiliaIbexaNewsletterBundle();
        $extension = $bundle->getContainerExtension();

        self::assertNotNull($extension);
        self::assertSame('masilia_ibexa_newsletter', $extension->getAlias());

        $container = new ContainerBuilder();
        $extension->load([], $container);

        self::assertSame([], $container->getAliases());
    }
}
