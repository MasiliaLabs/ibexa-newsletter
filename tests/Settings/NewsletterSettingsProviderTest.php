<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Tests\Settings;

use Masilia\IbexaNewsletter\Tests\Support\TestSettings;
use PHPUnit\Framework\TestCase;

final class NewsletterSettingsProviderTest extends TestCase
{
    public function testASettingNobodySaysKeepsTheDefaultOfTheValueObject(): void
    {
        $provider = TestSettings::fromParameters([]);

        self::assertFalse($provider->enabled());
        self::assertSame('default', $provider->settings()->listId);
        self::assertNull($provider->settings()->fromAddress);
        self::assertNull($provider->rateLimit('subscribe'));
    }

    public function testTheSettingsAreThoseOfTheNamespaceOfTheNewsletter(): void
    {
        $provider = TestSettings::fromParameters([
            'masilia_ibexa_newsletter:enabled' => true,
            'masilia_ibexa_newsletter:from_address' => 'news@example.org',
            'masilia_ibexa_newsletter:list_id' => 'fr',
            'masilia_ibexa_newsletter:rate_limit.subscribe.limit' => 5,
            'masilia_ibexa_newsletter:rate_limit.subscribe.interval' => '1 minute',
        ]);

        self::assertTrue($provider->enabled());
        self::assertSame('news@example.org', $provider->settings()->fromAddress);
        self::assertSame('fr', $provider->settings()->listId);
        self::assertSame(['limit' => 5, 'interval' => '1 minute'], $provider->rateLimit('subscribe'));
    }

    public function testTheSettingsOfMasiliaIbexaBlocksAreNotReadAnyMore(): void
    {
        // They were read, deprecated, until 0.11 of masilia/ibexa-blocks, which no longer accepts them.
        $provider = TestSettings::fromParameters([
            'masilia_ibexa_blocks:newsletter.list_id' => 'old',
            'masilia_ibexa_blocks:rate_limit.subscribe.limit' => 3,
            'masilia_ibexa_blocks:rate_limit.subscribe.interval' => '10 minutes',
            'masilia_ibexa_blocks:forms.from_address' => 'forms@example.org',
        ]);

        self::assertSame('default', $provider->settings()->listId);
        self::assertNull($provider->rateLimit('subscribe'));
        self::assertNotSame('forms@example.org', $provider->settings()->fromAddress);
    }

    public function testTheAddressOfTheRegistryOfTheSitesComesFirstThenTheConfiguredOne(): void
    {
        self::assertSame('site@example.org', TestSettings::fromParameters([
            'masilia_ibexa_sites:site_email' => 'site@example.org',
            'masilia_ibexa_newsletter:from_address' => 'news@example.org',
        ])->settings()->fromAddress);

        self::assertSame('news@example.org', TestSettings::fromParameters([
            'masilia_ibexa_newsletter:from_address' => 'news@example.org',
        ])->settings()->fromAddress);
    }

    public function testTheNameOfTheSiteInTheRegistryIsInTheTextsUnlessTheConfiguredTextHasItsOwnPlace(): void
    {
        $named = TestSettings::fromParameters(['masilia_ibexa_sites:site_name' => 'Acme'])->settings();
        self::assertSame('Confirm your subscription — Acme', $named->subject);
        self::assertSame('the Acme newsletter', $named->listName);

        $placed = TestSettings::fromParameters([
            'masilia_ibexa_sites:site_name' => 'Acme',
            'masilia_ibexa_newsletter:subject' => 'Welcome to {site_name}',
        ])->settings();
        self::assertSame('Welcome to Acme', $placed->subject);
    }

    public function testTheTextOfTheConsentAndItsVersionAreSettings(): void
    {
        self::assertSame('', TestSettings::fromParameters([])->settings()->consentText);
        self::assertSame('1', TestSettings::fromParameters([])->settings()->consentVersion);

        $settings = TestSettings::fromParameters([
            'masilia_ibexa_newsletter:consent_text' => 'I agree',
            'masilia_ibexa_newsletter:consent_version' => '2026-11',
        ])->settings();

        self::assertSame('I agree', $settings->consentText);
        self::assertSame('2026-11', $settings->consentVersion);
    }

    public function testTheTemplatesOfTheMailsAndThePagesAreNotSettings(): void
    {
        // They are found by their path through the design engine: a design overrides them by writing the same path in its theme.
        $values = get_object_vars(TestSettings::fromParameters([
            'masilia_ibexa_newsletter:confirmation_template' => 'emails/mine.html.twig',
            'masilia_ibexa_newsletter:status_template' => 'emails/mine.html.twig',
        ])->settings());

        self::assertArrayNotHasKey('confirmationTemplate', $values);
        self::assertArrayNotHasKey('statusTemplate', $values);
    }

    public function testTheTokensOfASiteAreReadOneByOneAndTheRestStaysDefault(): void
    {
        $tokens = TestSettings::fromParameters([
            'masilia_ibexa_newsletter:mail_tokens.primary' => '#0a7b5c',
            'masilia_ibexa_newsletter:mail_tokens.logo_url' => 'https://example.org/logo.png',
        ])->settings()->mailTokens;

        self::assertSame('#0a7b5c', $tokens->primary);
        self::assertSame('https://example.org/logo.png', $tokens->logoUrl);
        self::assertSame(\Masilia\IbexaNewsletter\Settings\MailTokens::TEXT, $tokens->text);
    }

    public function testATokenChangedForOneSiteaccessIsNotChangedForAnother(): void
    {
        // The resolver of Ibexa answers by scope: here, only the siteaccess "green" says its brand colour.
        $config = new class implements \Ibexa\Contracts\Core\SiteAccess\ConfigResolverInterface {
            public function getParameter(string $paramName, ?string $namespace = null, ?string $scope = null): mixed
            {
                return '#0a7b5c';
            }

            public function hasParameter(string $paramName, ?string $namespace = null, ?string $scope = null): bool
            {
                return $scope === 'green' && $paramName === 'mail_tokens.primary' && $namespace === 'masilia_ibexa_newsletter';
            }

            public function setDefaultNamespace(string $defaultNamespace): void
            {
            }

            public function getDefaultNamespace(): string
            {
                return 'masilia_ibexa_newsletter';
            }
        };
        $current = 'green';
        $sites = $this->createStub(\Ibexa\Core\MVC\Symfony\SiteAccess\SiteAccessServiceInterface::class);
        $sites->method('getCurrent')->willReturnCallback(function () use (&$current) {
            return new \Ibexa\Core\MVC\Symfony\SiteAccess($current);
        });
        $provider = new \Masilia\IbexaNewsletter\Settings\NewsletterSettingsProvider($config, null, $sites);

        self::assertSame('#0a7b5c', $provider->settings()->mailTokens->primary);

        $current = 'blue';
        $provider->reset();
        self::assertSame(\Masilia\IbexaNewsletter\Settings\MailTokens::PRIMARY, $provider->settings()->mailTokens->primary, 'another siteaccess keeps the default');
    }
}
