<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Tests\Bundle;

use Masilia\Bundle\IbexaNewsletter\Controller\NewsletterController;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/** The page, its Encore entries and its sources agree on their names: a rename in one place is caught here, not in the browser. */
final class AdminPageTest extends TestCase
{
    private const string RESOURCES = __DIR__.'/../../src/bundle/Resources';

    public function testTheTemplateNamesTheEntryTheEncoreConfigDeclaresAndTheRootTheScriptMounts(): void
    {
        $template = (string) file_get_contents(self::RESOURCES.'/views/themes/admin/newsletter/list.html.twig');
        $encore = (string) file_get_contents(self::RESOURCES.'/encore/ibexa.config.js');
        $script = (string) file_get_contents(self::RESOURCES.'/public/admin/newsletter/index.tsx');

        self::assertSame(1, preg_match("/kit_entry = '([a-z-]+)'/", $template, $entry));
        self::assertStringContainsString("'ibexa-admin-ui-masilia-".substr($entry[1], strlen('masilia-'))."-js'", $encore);
        self::assertStringContainsString("'ibexa-admin-ui-masilia-".substr($entry[1], strlen('masilia-'))."-css'", $encore);

        self::assertSame(1, preg_match("/id: '([a-z-]+)'/", $template, $root));
        self::assertStringContainsString("'".$root[1]."'", $script);
        self::assertStringContainsString("path('masilia.ibexa_newsletter.api.lists')", $template);
    }

    public function testTheEntriesPointAtFilesThatExist(): void
    {
        $encore = (string) file_get_contents(self::RESOURCES.'/encore/ibexa.config.js');
        preg_match_all("#'\.\./(public/[^']+)'#", $encore, $matches);

        self::assertCount(2, $matches[1]);
        foreach ($matches[1] as $file) {
            self::assertFileExists(self::RESOURCES.'/'.$file);
        }
    }

    public function testThePageRouteIsTheOneTheMenuLinksTo(): void
    {
        $route = (new ReflectionMethod(NewsletterController::class, 'list'))->getAttributes()[0]->getArguments();

        self::assertSame('masilia.ibexa_newsletter.list', $route['name']);
        self::assertStringContainsString("'masilia.ibexa_newsletter.list'", (string) file_get_contents(__DIR__.'/../../src/bundle/EventListener/MainMenuBuilderListener.php'));
    }
}
