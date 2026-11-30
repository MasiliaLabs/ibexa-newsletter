<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Tests\Bundle\DependencyInjection;

use Masilia\Bundle\IbexaNewsletter\DependencyInjection\Configuration;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\Definition\Processor;

/** The templates are found by their path through the design engine: no setting names them. */
final class ConfigurationTest extends TestCase
{
    /**
     * @param array<string, mixed> $scope
     *
     * @return array<string, mixed>
     */
    private function process(array $scope): array
    {
        return (new Processor())->processConfiguration(new Configuration(), [['system' => ['default' => $scope]]]);
    }

    public function testTheSettingsOfASiteAreAccepted(): void
    {
        $config = $this->process(['enabled' => true, 'from_address' => 'news@example.org', 'list_name' => 'our newsletter']);

        self::assertTrue($config['system']['default']['enabled']);
    }

    public function testTheTemplateSettingsAreRefused(): void
    {
        foreach (['confirmation_template', 'status_template'] as $gone) {
            try {
                $this->process([$gone => 'emails/mine.html.twig']);
                self::fail($gone.' is refused.');
            } catch (InvalidConfigurationException $e) {
                self::assertStringContainsString('Unrecognized option "'.$gone.'"', $e->getMessage());
            }
        }
    }

    public function testTheLookOfASiteIsSetTokenByToken(): void
    {
        $config = $this->process(['mail_tokens' => ['primary' => '#0a7b5c', 'font_family' => 'Inter, Arial, sans-serif']]);

        self::assertSame('#0a7b5c', $config['system']['default']['mail_tokens']['primary']);
        $this->expectException(InvalidConfigurationException::class);
        $this->process(['mail_tokens' => ['colour' => 'red']]);
    }
}
