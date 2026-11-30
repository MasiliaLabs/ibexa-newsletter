<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Tests\Bundle\Views;

use Masilia\Bundle\IbexaNewsletter\Twig\NewsletterExtension;
use Masilia\IbexaNewsletter\Tests\Support\TestSettings;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\RequestContext;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\Loader\ChainLoader;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFilter;
use Twig\TwigFunction;

/** The templates the package brings for the front office, rendered the way the design engine finds them: `@ibexadesign` is the `standard` theme of the bundle. */
final class DefaultTemplatesTest extends TestCase
{
    private const string VIEWS = __DIR__.'/../../../src/bundle/Resources/views/themes/standard';

    /**
     * @param array<string, mixed>  $parameters The settings of the site
     * @param array<string, string> $override   Templates of a design, found before the ones of the package
     */
    private function twig(array $parameters = [], array $override = []): Environment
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
        $filesystem = new FilesystemLoader();
        $filesystem->addPath(self::VIEWS, 'ibexadesign');
        $twig = new Environment(new ChainLoader([new ArrayLoader($override), $filesystem]), ['strict_variables' => true, 'autoescape' => 'html']);
        // What the application brings: the translator and the asset helper, in the simplest form.
        $twig->addFilter(new TwigFilter('trans', static fn (string $id, array $parameters = [], ?string $domain = null): string => strtr($id, $parameters)));
        $twig->addFunction(new TwigFunction('asset', static fn (string $path): string => '/'.$path));
        $twig->addExtension(new NewsletterExtension(TestSettings::fromParameters($parameters + ['masilia_ibexa_newsletter:enabled' => true, 'masilia_ibexa_sites:site_name' => 'Acme']), $urls));

        return $twig;
    }

    private function tokens(Environment $twig): object
    {
        return $twig->getExtension(NewsletterExtension::class)->newsletter()->tokens;
    }

    public function testTheConfirmationMailCarriesTheLinkTheNameAndTheColoursOfTheSite(): void
    {
        $twig = $this->twig(['masilia_ibexa_newsletter:mail_tokens.primary' => '#0a7b5c', 'masilia_ibexa_newsletter:mail_tokens.logo_url' => 'https://acme.test/logo.png']);

        $html = $twig->render('@ibexadesign/emails/subscription_confirmation.html.twig', ['subscriber' => (object) ['name' => 'Ada'], 'confirmUrl' => 'https://acme.test/subscription/confirm/abc', 'tokens' => $this->tokens($twig)]);

        self::assertSame(3, substr_count($html, 'https://acme.test/subscription/confirm/abc'), 'the button, the fallback link and its text');
        self::assertStringContainsString('Hello Ada,', $html);
        self::assertStringContainsString('background:#0a7b5c', $html, 'the colour of the site');
        self::assertStringContainsString('<img src="https://acme.test/logo.png" alt="Acme"', $html);
    }

    public function testWithoutALogoTheNameOfTheSiteIsTheHeaderAndWithoutANameTheGreetingStaysPolite(): void
    {
        $twig = $this->twig();

        $html = $twig->render('@ibexadesign/emails/subscription_confirmation.html.twig', ['subscriber' => (object) ['name' => null], 'confirmUrl' => 'https://acme.test/c', 'tokens' => $this->tokens($twig)]);

        self::assertStringContainsString('>Acme</span>', $html);
        self::assertStringContainsString('Hello,', $html);
        self::assertStringNotContainsString('<img', $html);
    }

    public function testTheStatusPageIsColouredByWhatHappenedAndEscapesWhatItIsGiven(): void
    {
        $twig = $this->twig();
        $page = fn (string $status): string => $twig->render('@ibexadesign/emails/subscription_status.html.twig', ['status' => $status, 'title' => 'Done <b>x</b>', 'message' => '<script>alert(1)</script>', 'tokens' => $this->tokens($twig)]);

        self::assertStringContainsString('#15803d', $page('success'));
        self::assertStringContainsString('#b91c1c', $page('error'));
        self::assertStringContainsString('#1f4e79', $page('info'), 'an information is in the brand colour');
        self::assertStringNotContainsString('<script>', $page('success'));
        self::assertStringContainsString('&lt;script&gt;', $page('success'));
    }

    public function testTheUnsubscribePageAsksForAPost(): void
    {
        $twig = $this->twig(['masilia_ibexa_newsletter:mail_tokens.primary' => '#aa0000']);

        $html = $twig->render('@ibexadesign/emails/unsubscribe_confirm.html.twig', ['title' => 'Unsubscribe', 'message' => 'Stop receiving it?', 'button' => 'Yes, unsubscribe me', 'tokens' => $this->tokens($twig)]);

        self::assertStringContainsString('<form method="post" action="">', $html);
        self::assertStringContainsString('Yes, unsubscribe me', $html);
        self::assertStringContainsString('background:#aa0000', $html);
    }

    public function testTheMailOfACampaignWearsTheColoursOfTheSiteToo(): void
    {
        $twig = $this->twig(['masilia_ibexa_newsletter:mail_tokens.primary' => '#0a7b5c', 'masilia_ibexa_newsletter:mail_tokens.link' => '#c2410c']);

        $html = $twig->render('@ibexadesign/emails/newsletter/campaign.html.twig', [
            'campaign' => null, 'subject' => 'News of May', 'preheader' => 'Pre', 'intro_paragraphs' => ['Hello'], 'subscriber' => null,
            'items' => [['title' => 'A story', 'summary' => 'About it', 'image' => null, 'url' => 'https://acme.test/story']],
            'list_name' => 'the Acme newsletter', 'unsubscribe_url' => '#u', 'tokens' => $this->tokens($twig),
        ]);

        self::assertStringContainsString('background:#0a7b5c', $html);
        self::assertStringContainsString('color:#c2410c', $html, 'the links');
        self::assertStringContainsString('News of May', $html);
        self::assertStringContainsString('the Acme newsletter', $html);
    }

    public function testAValueThatIsNotSafeNeverReachesAStyle(): void
    {
        $twig = $this->twig(['masilia_ibexa_newsletter:mail_tokens.primary' => 'red;background:url(//evil)', 'masilia_ibexa_newsletter:mail_tokens.logo_url' => 'javascript:alert(1)']);

        $html = $twig->render('@ibexadesign/emails/subscription_confirmation.html.twig', ['subscriber' => (object) ['name' => null], 'confirmUrl' => 'https://acme.test/c', 'tokens' => $this->tokens($twig)]);

        self::assertStringNotContainsString('evil', $html);
        self::assertStringNotContainsString('javascript', $html);
        self::assertStringContainsString('background:#1f4e79', $html, 'the default colour');
    }

    public function testTheSubscribeWindowIsADialogForTheSiteWithItsAssetsItsEndpointAndItsColours(): void
    {
        $html = $this->twig(['masilia_ibexa_newsletter:consent_text' => 'I agree to the privacy policy', 'masilia_ibexa_newsletter:mail_tokens.primary' => '#0a7b5c'])->render('@ibexadesign/modals/subscribe-popup.twig');

        self::assertStringContainsString('<dialog id="masilia-newsletter"', $html);
        self::assertStringContainsString('data-endpoint="/api/subscribe"', $html);
        self::assertStringContainsString('/bundles/masiliaibexanewsletter/front/newsletter-modal.css', $html);
        self::assertStringContainsString('/bundles/masiliaibexanewsletter/front/newsletter-modal.js', $html);
        self::assertStringContainsString('--masilia-newsletter-primary:#0a7b5c', $html);
        self::assertStringContainsString('I agree to the privacy policy', $html, 'what the visitor is told is the consent text of the site');
        self::assertStringContainsString('Subscribe to the Acme newsletter and get it by email.', $html);
        self::assertStringContainsString('name="website"', $html, 'the honeypot');
    }

    public function testTheSubscribeWindowSaysItsOwnConsentWhenTheSiteWroteNone(): void
    {
        $html = $this->twig()->render('@ibexadesign/modals/subscribe-popup.twig');

        self::assertStringContainsString('I agree to receive this newsletter.', $html);
    }

    public function testASiteThatDidNotTurnTheNewsletterOnHasNoWindow(): void
    {
        $html = $this->twig(['masilia_ibexa_newsletter:enabled' => false])->render('@ibexadesign/modals/subscribe-popup.twig');

        self::assertSame('', trim($html));
    }

    public function testATemplateOfTheDesignComesBeforeTheOneOfThePackage(): void
    {
        $twig = $this->twig([], ['@ibexadesign/modals/subscribe-popup.twig' => 'THE DESIGN\'S OWN WINDOW']);

        self::assertSame('THE DESIGN\'S OWN WINDOW', $twig->render('@ibexadesign/modals/subscribe-popup.twig'));
    }
}
