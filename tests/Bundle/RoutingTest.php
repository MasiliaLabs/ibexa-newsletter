<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Tests\Bundle;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/** The names that the routes had in masilia/ibexa-blocks stay, as aliases of the new ones, with the same URLs. */
final class RoutingTest extends TestCase
{
    private const array OLD_TO_NEW = [
        'api_subscribe' => 'masilia_ibexa_newsletter_subscribe',
        'subscription_confirm' => 'masilia_ibexa_newsletter_confirm',
        'subscription_unsubscribe' => 'masilia_ibexa_newsletter_unsubscribe',
        'subscription_unsubscribe_confirmed' => 'masilia_ibexa_newsletter_unsubscribe_confirmed',
    ];

    public function testEveryOldNameIsAnAliasOfTheNewOneAndIsDeprecated(): void
    {
        $routes = Yaml::parseFile(__DIR__.'/../../src/bundle/Resources/config/routing.yaml');

        foreach (self::OLD_TO_NEW as $old => $new) {
            self::assertSame($new, $routes[$old]['alias'] ?? null, $old);
            self::assertSame('masilia/ibexa-newsletter', $routes[$old]['deprecated']['package'] ?? null, $old);
        }
    }

    public function testTheControllerDefinesTheNewNames(): void
    {
        $source = (string) file_get_contents(__DIR__.'/../../src/bundle/Controller/SubscriptionController.php');

        foreach (self::OLD_TO_NEW as $new) {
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
