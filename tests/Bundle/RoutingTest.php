<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Tests\Bundle;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/** The routes of the newsletter have the names of the package; the names they had in masilia/ibexa-blocks are gone. */
final class RoutingTest extends TestCase
{
    private const array NAMES = [
        'masilia_ibexa_newsletter_subscribe',
        'masilia_ibexa_newsletter_confirm',
        'masilia_ibexa_newsletter_unsubscribe',
        'masilia_ibexa_newsletter_unsubscribe_confirmed',
    ];

    public function testTheOldNamesOfMasiliaIbexaBlocksAreNotAliasesAnyMore(): void
    {
        $routes = Yaml::parseFile(__DIR__.'/../../src/bundle/Resources/config/routing.yaml');

        foreach (['api_subscribe', 'subscription_confirm', 'subscription_unsubscribe', 'subscription_unsubscribe_confirmed'] as $old) {
            self::assertArrayNotHasKey($old, $routes);
        }
    }

    public function testTheControllerDefinesTheNewNames(): void
    {
        $source = (string) file_get_contents(__DIR__.'/../../src/bundle/Controller/SubscriptionController.php');

        foreach (self::NAMES as $new) {
            self::assertStringContainsString("name: '".$new."'", $source);
        }
    }

    public function testTheRoutesOfTheAdminAreForTheSiteaccessesOfTheAdminOnly(): void
    {
        $routes = Yaml::parseFile(__DIR__.'/../../src/bundle/Resources/config/routing_admin.yaml');

        self::assertSame('../../Controller/AdminApiController.php', $routes['masilia_ibexa_newsletter_admin']['resource']);
        self::assertSame('../../Controller/NewsletterController.php', $routes['masilia_ibexa_newsletter_admin_page']['resource']);
        self::assertSame('%admin_group_name%', $routes['masilia_ibexa_newsletter_admin_page']['defaults']['siteaccess_group_whitelist']);
        self::assertSame('%admin_group_name%', $routes['masilia_ibexa_newsletter_admin']['defaults']['siteaccess_group_whitelist']);
    }
}
