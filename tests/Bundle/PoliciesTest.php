<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Tests\Bundle;

use Ibexa\Bundle\Core\DependencyInjection\Configuration\ConfigBuilderInterface;
use Masilia\Bundle\IbexaNewsletter\Security\NewsletterPolicyProvider;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Resource\ResourceInterface;
use Symfony\Component\Yaml\Yaml;

/** The policies of the module: the ones the controller asks for exist, and every one has a label in both languages. */
final class PoliciesTest extends TestCase
{
    private const string CONFIG = __DIR__.'/../../src/bundle/Resources/config';

    public function testTheModuleHasTheFourFunctions(): void
    {
        $policies = Yaml::parseFile(self::CONFIG.'/policies.yaml');

        self::assertSame(['view_subscribers', 'manage_subscribers', 'export_subscribers', 'send'], array_keys($policies['masilia_newsletter']));
    }

    public function testTheControllerAsksOnlyForFunctionsThatExist(): void
    {
        $functions = array_keys(Yaml::parseFile(self::CONFIG.'/policies.yaml')['masilia_newsletter']);
        $source = (string) file_get_contents(__DIR__.'/../../src/bundle/Controller/AdminApiController.php').(string) file_get_contents(__DIR__.'/../../src/bundle/Controller/CampaignApiController.php');
        preg_match_all("/new Attribute\\('masilia_newsletter', '([a-z_]+)'\\)/", $source, $matches);

        self::assertNotSame([], $matches[1]);
        self::assertContains('send', $matches[1], 'the campaigns need the policy that is given with care');
        self::assertSame([], array_diff(array_unique($matches[1]), $functions));
    }

    #[DataProvider('languages')]
    public function testEveryPolicyHasALabelInTheLanguage(string $language): void
    {
        $xml = (string) file_get_contents(self::CONFIG.'/../translations/forms.'.$language.'.xlf');

        foreach (['', '.all_functions', '.view_subscribers', '.manage_subscribers', '.export_subscribers', '.send'] as $suffix) {
            self::assertStringContainsString('id="role.policy.masilia_newsletter'.$suffix.'"', $xml, $language.$suffix);
        }
    }

    /** @return iterable<string, array{string}> */
    public static function languages(): iterable
    {
        yield 'en' => ['en'];
        yield 'fr' => ['fr'];
    }

    public function testTheBundleGivesItsPoliciesToIbexa(): void
    {
        $builder = new class implements ConfigBuilderInterface {
            /** @var list<array<string, mixed>> */
            public array $configs = [];

            public function addConfig(array $config): void
            {
                $this->configs[] = $config;
            }

            public function addResource(ResourceInterface $resource): void
            {
            }
        };

        (new NewsletterPolicyProvider())->addPolicies($builder);

        self::assertArrayHasKey('masilia_newsletter', $builder->configs[0]);
    }

    public function testEveryFunctionCanBeLimitedToSiteaccesses(): void
    {
        foreach (Yaml::parseFile(self::CONFIG.'/policies.yaml')['masilia_newsletter'] as $function => $limitations) {
            self::assertSame(['SiteAccess'], $limitations, $function.': the role editor offers the limitation of siteaccesses');
        }
    }
}
