<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaNewsletter\DependencyInjection;

use Ibexa\Bundle\Core\DependencyInjection\Configuration\SiteAccessAware\ConfigurationProcessor;
use Masilia\Contracts\IbexaAi\Os\Capability;
use Masilia\IbexaNewsletter\Deliverability\WebhookAdapter;
use Masilia\IbexaNewsletter\RateLimit\RequestRateLimits;
use Masilia\IbexaNewsletter\Settings\NewsletterSettingsProvider;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Loader\YamlFileLoader;
use Symfony\Component\DependencyInjection\Reference;

/**
 * @internal
 */
final class MasiliaIbexaNewsletterExtension extends Extension implements PrependExtensionInterface
{
    /** The subscribers table and its entity belong to the package: mapped, and migrated, next to the project's own. */
    public function prepend(ContainerBuilder $container): void
    {
        // The texts of the admin page (React) come from the translation domain of this bundle, published to the scripts of the admin.
        if ($container->hasExtension('bazinga_js_translation')) {
            $container->prependExtensionConfig('bazinga_js_translation', ['active_domains' => ['masilia_ibexa_newsletter']]);
        }
        // What the Universal Discovery Widget offers to pick the contents of a campaign: one at a time, any content.
        if ($container->hasExtension('ibexa')) {
            $container->prependExtensionConfig('ibexa', ['system' => ['default' => ['universal_discovery_widget_module' => ['configuration' => [
                'masilia_newsletter_content' => ['multiple' => false, 'containers_only' => false, 'allow_confirmation' => true, 'allow_redirects' => false],
            ]]]]]);
        }
        if (!$container->hasExtension('doctrine')) {
            return;
        }

        $container->prependExtensionConfig('doctrine', ['orm' => ['mappings' => ['MasiliaIbexaNewsletter' => [
            'type' => 'attribute',
            'is_bundle' => false,
            'dir' => __DIR__.'/../../lib/Persistence/Entity',
            'prefix' => 'Masilia\\IbexaNewsletter\\Persistence\\Entity',
            'alias' => 'MasiliaIbexaNewsletter',
        ]]]]);
        if ($container->hasExtension('doctrine_migrations')) {
            $container->prependExtensionConfig('doctrine_migrations', ['migrations_paths' => [
                'Masilia\\Bundle\\IbexaNewsletter\\Migrations' => __DIR__.'/../Migrations',
            ]]);
        }
    }

    public function getAlias(): string
    {
        return 'masilia_ibexa_newsletter';
    }

    public function load(array $configs, ContainerBuilder $container): void
    {
        $config = $this->processConfiguration(new Configuration(), $configs);

        $loader = new YamlFileLoader($container, new FileLocator(__DIR__.'/../Resources/config'));
        $loader->load('services.yaml');
        // The capabilities of the assistant only when masilia/ibexa-ai is there to run them.
        if (interface_exists(Capability::class)) {
            $loader->load('capabilities.yaml');
        }
        foreach ((array) ($config['sending'] ?? []) as $name => $value) {
            $container->setParameter('masilia_ibexa_newsletter.sending.'.$name, $value);
        }
        // An adapter that a project (or another package) adds is found by the webhook without being listed.
        $container->registerForAutoconfiguration(WebhookAdapter::class)->addTag('masilia.newsletter.webhook');
        foreach ((array) ($config['deliverability'] ?? []) as $name => $value) {
            $container->setParameter('masilia_ibexa_newsletter.deliverability.'.$name, $value);
        }
        $container->register(RequestRateLimits::class, RequestRateLimits::class)->setArguments([new Reference(NewsletterSettingsProvider::class), new Reference('cache.app', ContainerBuilder::NULL_ON_INVALID_REFERENCE)]);

        // The settings that change from one site to the next: read with the ConfigResolver, in the "masilia_ibexa_newsletter"
        // namespace, setting by setting, so that a site that says one leaves the others to its group or to "default".
        $processor = new ConfigurationProcessor($container, 'masilia_ibexa_newsletter');
        foreach ((array) ($config['system'] ?? []) as $scope => $settings) {
            foreach (self::leaves((array) $settings, '') as $name => $value) {
                $processor->getContextualizer()->setContextualParameter($name, $scope, $value);
            }
        }
    }

    /**
     * The settings of a scope, by their dotted names.
     *
     * @param array<string, mixed> $node
     *
     * @return array<string, mixed>
     */
    private static function leaves(array $node, string $prefix): array
    {
        $leaves = [];
        foreach ($node as $key => $value) {
            $name = $prefix === '' ? $key : $prefix.'.'.$key;
            if (is_array($value) && !array_is_list($value)) {
                $leaves += self::leaves($value, $name);
            } else {
                $leaves[$name] = $value;
            }
        }

        return $leaves;
    }
}
