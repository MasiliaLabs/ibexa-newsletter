<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaNewsletter\DependencyInjection;

use Ibexa\Bundle\Core\DependencyInjection\Configuration\SiteAccessAware;
use Symfony\Component\Config\Definition\Builder\ArrayNodeDefinition;
use Symfony\Component\Config\Definition\Builder\TreeBuilder;

/**
 * @internal
 */
final class Configuration extends SiteAccessAware\Configuration
{
    public function getConfigTreeBuilder(): TreeBuilder
    {
        $tree = new TreeBuilder('masilia_ibexa_newsletter');
        $root = $tree->getRootNode();

        // What changes from one site to the next (under `system`: a siteaccess or a siteaccess group). No default in these nodes: a
        // scope that does not say a setting leaves it to the scope below (siteaccess, group, default).
        $this->generateScopeBaseNode($root)
            ->booleanNode('enabled')
                ->info('Subscribing to the newsletter on this site (POST /api/subscribe, /subscription/confirm/{token}, /subscription/unsubscribe/{token})')
            ->end()
            ->scalarNode('from_address')->info('The mails are sent from it (the address of the site in the registry of the sites comes first)')->end()
            ->scalarNode('subject')->info('The subject of the confirmation mail; {site_name} is the name of the site in the registry')->end()
            ->scalarNode('list_name')->info('What the visitor subscribed to, in the page that confirms it')->end()
            ->scalarNode('list_id')->info('The list of subscribers of the site: sites that give the same one share them, the others have their own (default: "default")')->end()
            ->scalarNode('consent_text')->info('What a visitor is told when they subscribe, kept as the proof of their consent (the text of the form, say)')->end()
            ->scalarNode('consent_version')->info('The version of that text: change it when the text changes (default "1")')->end()
            ->scalarNode('summary_fields')->info('Fields, comma separated: the first filled one is the summary of a content in a campaign')->end()
            ->scalarNode('image_fields')->info('Fields, comma separated: the first filled one is the image of a content in a campaign')->end()
            ->booleanNode('tracking')->info('Openings and clicks may be counted for the campaigns that ask for it. Off by default: turn it on only when the people are told (the consent text says so)')->end()
            ->scalarNode('image_variation')->info('The image variation used in a campaign (default "medium")')->end()
            ->append($this->mailTokens())
            ->append($this->rateLimit())
        ->end();

        // How a campaign goes out: the same for every site (it is about the workers, not about a site).
        $root->append($this->sending());
        $root->append($this->deliverability());

        return $tree;
    }

    private function deliverability(): ArrayNodeDefinition
    {
        $node = (new TreeBuilder('deliverability'))->getRootNode();
        $node
            ->addDefaultsIfNotSet()
            ->info('What the mail provider tells the newsletter (bounces, complaints) at /newsletter/webhook/<provider>')
            ->children()
                ->scalarNode('webhook_secret')->defaultValue('')->info('The secret of the webhook (a long random string, in an environment variable). Empty: the webhook is off.')->end()
                ->integerNode('soft_bounce_limit')->min(1)->defaultValue(3)->info('An address that bounces for now this many times in the days below is refused')->end()
                ->integerNode('soft_bounce_days')->min(1)->defaultValue(30)->end()
            ->end();

        return $node;
    }

    private function sending(): ArrayNodeDefinition
    {
        $node = (new TreeBuilder('sending'))->getRootNode();
        $node
            ->addDefaultsIfNotSet()
            ->info('How a campaign goes out (route the messages Masilia\\IbexaNewsletter\\Campaign\\Message\\SendBatch and SendCampaign to a Messenger transport to send in the background)')
            ->children()
                ->integerNode('batch_size')->min(1)->max(1000)->defaultValue(50)->info('How many people one message of the queue writes to')->end()
                ->integerNode('messages_per_minute')->min(0)->defaultValue(120)->info('The pace of the sending: the next batch waits for it. 0 is no limit.')->end()
                ->integerNode('max_attempts')->min(1)->max(10)->defaultValue(3)->info('How many times a mail that failed is tried in all (a retry of the report counts)')->end()
                ->integerNode('confirm_above')->min(0)->defaultValue(1000)->info('A campaign for more people than this asks for its name to be typed before it goes out (0: always)')->end()
            ->end();

        return $node;
    }

    private function mailTokens(): ArrayNodeDefinition
    {
        $node = (new TreeBuilder('mail_tokens'))->getRootNode();
        $node
            ->info('The look of the mails and of the pages of the newsletter for this site: one value at a time (a site that changes `primary` keeps the rest from its group or from "default"). A mail client ignores CSS variables, so the templates write them in their inline styles. To change a template altogether, write it under templates/themes/<design>/ at the same path.')
            ->children()
                ->scalarNode('primary')->info('The brand colour (header, buttons), #rgb or #rrggbb')->end()
                ->scalarNode('primary_contrast')->info('What is written on the brand colour')->end()
                ->scalarNode('text')->info('The body text')->end()
                ->scalarNode('muted')->info('The small print')->end()
                ->scalarNode('background')->info('Behind the mail')->end()
                ->scalarNode('surface')->info('The card that holds the mail')->end()
                ->scalarNode('link')->info('The links (the brand colour when not set)')->end()
                ->scalarNode('font_family')->info('Font names and commas only, with a generic family at the end: "Inter, Arial, sans-serif"')->end()
                ->scalarNode('radius')->info('The rounding of the card and the buttons, 0 to 32 (px)')->end()
                ->scalarNode('logo_url')->info('An https address of the logo, shown in the header (none: the name of the site)')->end()
            ->end();

        return $node;
    }

    private function rateLimit(): ArrayNodeDefinition
    {
        $node = (new TreeBuilder('rate_limit'))->getRootNode();
        $node
            ->info('How often a visitor may use the public endpoints of the newsletter (needs symfony/rate-limiter). Nothing is limited by default.')
            ->children()
                ->arrayNode('subscribe')
                    ->info('POST /api/subscribe')
                    ->children()
                        ->integerNode('limit')->info('The number of requests allowed in the interval')->end()
                        ->scalarNode('interval')->info('The interval: "1 minute", "15 minutes", "1 hour"')->end()
                    ->end()
                ->end()
            ->end();

        return $node;
    }
}
