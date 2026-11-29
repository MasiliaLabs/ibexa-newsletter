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

    public function testTheSettingsOfMasiliaIbexaBlocksAreStillReadAndTheDeprecationSaysWhereToMoveThem(): void
    {
        $this->expectUserDeprecationMessage('Since masilia/ibexa-newsletter 1.0: The setting "masilia_ibexa_blocks.newsletter.list_id" is read for the newsletter: move it to "masilia_ibexa_newsletter.list_id".');

        $provider = TestSettings::fromParameters(['masilia_ibexa_blocks:newsletter.list_id' => 'old']);

        self::assertSame('old', $provider->settings()->listId);
    }

    public function testTheNewNamespaceComesBeforeTheOldOne(): void
    {
        $provider = TestSettings::fromParameters([
            'masilia_ibexa_newsletter:list_id' => 'new',
            'masilia_ibexa_blocks:newsletter.list_id' => 'old',
        ]);

        self::assertSame('new', $provider->settings()->listId);
    }

    public function testTheLimitsThatLivedInTheRateLimitOfBlocksAreStillRead(): void
    {
        $this->expectUserDeprecationMessageMatches('/"masilia_ibexa_blocks\.rate_limit\.subscribe\.limit".*"masilia_ibexa_newsletter\.rate_limit\.subscribe\.limit"/');

        $provider = TestSettings::fromParameters([
            'masilia_ibexa_blocks:rate_limit.subscribe.limit' => 3,
            'masilia_ibexa_blocks:rate_limit.subscribe.interval' => '10 minutes',
        ]);

        self::assertSame(['limit' => 3, 'interval' => '10 minutes'], $provider->rateLimit('subscribe'));
    }

    public function testTheAddressOfTheRegistryOfTheSitesComesFirstThenTheConfiguredOneThenTheOneOfTheForms(): void
    {
        self::assertSame('site@example.org', TestSettings::fromParameters([
            'masilia_ibexa_sites:site_email' => 'site@example.org',
            'masilia_ibexa_newsletter:from_address' => 'news@example.org',
        ])->settings()->fromAddress);

        self::assertSame('news@example.org', TestSettings::fromParameters([
            'masilia_ibexa_newsletter:from_address' => 'news@example.org',
        ])->settings()->fromAddress);

        $this->expectUserDeprecationMessageMatches('/"masilia_ibexa_blocks\.forms\.from_address"/');
        self::assertSame('forms@example.org', TestSettings::fromParameters([
            'masilia_ibexa_blocks:forms.from_address' => 'forms@example.org',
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

    public function testTheAddressOfTheFormsIsNotLookedAtWhenABetterOneIsSaid(): void
    {
        $deprecations = [];
        set_error_handler(static function (int $level, string $message) use (&$deprecations): bool {
            $deprecations[] = $message;

            return true;
        }, E_USER_DEPRECATED);

        try {
            $fromRegistry = TestSettings::fromParameters([
                'masilia_ibexa_sites:site_email' => 'site@example.org',
                'masilia_ibexa_blocks:forms.from_address' => 'forms@example.org',
            ])->settings()->fromAddress;
            $configured = TestSettings::fromParameters([
                'masilia_ibexa_newsletter:from_address' => 'news@example.org',
                'masilia_ibexa_blocks:forms.from_address' => 'forms@example.org',
            ])->settings()->fromAddress;
        } finally {
            restore_error_handler();
        }

        self::assertSame('site@example.org', $fromRegistry);
        self::assertSame('news@example.org', $configured);
        self::assertSame([], $deprecations, 'the setting of the forms is the forms\' own, nobody has to move it');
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
}
