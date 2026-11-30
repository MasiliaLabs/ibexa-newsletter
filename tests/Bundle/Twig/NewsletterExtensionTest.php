<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Tests\Bundle\Twig;

use Masilia\Bundle\IbexaNewsletter\Twig\NewsletterExtension;
use Masilia\IbexaNewsletter\Tests\Support\TestSettings;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\RequestContext;

/** masilia_newsletter(): what the front office may know about the newsletter of the site served. */
final class NewsletterExtensionTest extends TestCase
{
    private function extension(array $parameters): NewsletterExtension
    {
        $urls = new class implements UrlGeneratorInterface {
            public function generate(string $name, array $parameters = [], int $referenceType = self::ABSOLUTE_PATH): string
            {
                return '/api/subscribe';
            }

            public function setContext(RequestContext $context): void
            {
            }

            public function getContext(): RequestContext
            {
                return new RequestContext();
            }
        };

        return new NewsletterExtension(TestSettings::fromParameters($parameters), $urls);
    }

    public function testTheFunctionIsDeclared(): void
    {
        $names = array_map(static fn ($function): string => $function->getName(), $this->extension([])->getFunctions());

        self::assertSame(['masilia_newsletter'], $names);
    }

    public function testASiteThatTurnedItOnGetsItsNamesItsConsentTextItsAddressAndItsTokens(): void
    {
        $view = $this->extension([
            'masilia_ibexa_newsletter:enabled' => true,
            'masilia_ibexa_newsletter:consent_text' => 'I agree to receive the newsletter of Acme',
            'masilia_ibexa_newsletter:mail_tokens.primary' => '#0a7b5c',
            'masilia_ibexa_sites:site_name' => 'Acme',
        ])->newsletter();

        self::assertTrue($view->enabled);
        self::assertSame('Acme', $view->siteName);
        self::assertSame('the Acme newsletter', $view->listName);
        self::assertSame('I agree to receive the newsletter of Acme', $view->consentText);
        self::assertSame('/api/subscribe', $view->subscribeUrl);
        self::assertSame('#0a7b5c', $view->tokens->primary);
    }

    public function testASiteThatDidNotTurnItOnIsToldSo(): void
    {
        self::assertFalse($this->extension([])->newsletter()->enabled);
    }

    public function testAProjectWithoutThePublicRoutesStillRendersItsMails(): void
    {
        $urls = new class implements UrlGeneratorInterface {
            public function generate(string $name, array $parameters = [], int $referenceType = self::ABSOLUTE_PATH): string
            {
                throw new \Symfony\Component\Routing\Exception\RouteNotFoundException($name);
            }

            public function setContext(RequestContext $context): void
            {
            }

            public function getContext(): RequestContext
            {
                return new RequestContext();
            }
        };

        $view = (new NewsletterExtension(TestSettings::fromParameters([]), $urls))->newsletter();

        self::assertSame('', $view->subscribeUrl);
    }
}
