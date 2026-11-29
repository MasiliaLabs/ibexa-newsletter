<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Tests\Campaign;

use LogicException;
use Masilia\IbexaNewsletter\Campaign\CampaignRenderer;
use Masilia\IbexaNewsletter\Campaign\ContentItem;
use Masilia\IbexaNewsletter\Campaign\ContentItems;
use Masilia\IbexaNewsletter\Campaign\ScopeRunner;
use Masilia\IbexaNewsletter\Persistence\Entity\Campaign;
use Masilia\IbexaNewsletter\Persistence\Entity\Subscriber;
use Masilia\IbexaNewsletter\Subscription\SubscriptionMailer;
use Masilia\IbexaNewsletter\Subscription\Subscriptions;
use Masilia\IbexaNewsletter\Tests\Support\CountingMailer;
use Masilia\IbexaNewsletter\Tests\Support\InMemoryStores;
use Masilia\IbexaNewsletter\Tests\Support\TestSettings;
use Masilia\IbexaNewsletter\Tracking\TrackingLinks;
use Masilia\IbexaNewsletter\Tracking\TrackingSigner;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use ReflectionProperty;
use stdClass;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\RequestContext;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

final class CampaignRendererTest extends TestCase
{
    /** @var list<string> The siteaccesses the scope was entered for */
    private array $scopes = [];

    /**
     * @param array<string, string> $templates
     * @param array<string, mixed>  $settings
     */
    private function renderer(array $templates, array $settings = [], ?InMemoryStores $stores = null): CampaignRenderer
    {
        $stores ??= new InMemoryStores();
        $settings += ['masilia_ibexa_newsletter:from_address' => 'news@example.org', 'masilia_ibexa_newsletter:list_name' => 'the Acme newsletter'];
        $provider = TestSettings::fromParameters($settings);
        $urls = new class implements UrlGeneratorInterface {
            public function generate(string $name, array $parameters = [], int $referenceType = self::ABSOLUTE_PATH): string
            {
                $path = '/subscription/unsubscribe/'.$parameters['token'].(isset($parameters['c']) ? '?c='.$parameters['c'] : '');

                return $referenceType === self::ABSOLUTE_URL ? 'https://request.test'.$path : $path;
            }

            public function setContext(RequestContext $context): void
            {
            }

            public function getContext(): RequestContext
            {
                return new RequestContext();
            }
        };
        $scope = new class($this->scopes) implements ScopeRunner {
            /** @param list<string> $entered */
            public function __construct(private array &$entered)
            {
            }

            public function run(string $siteaccess, callable $callback): mixed
            {
                $this->entered[] = $siteaccess;

                return $callback();
            }
        };
        $items = new class implements ContentItems {
            public function for(Campaign $campaign): array
            {
                return array_map(static fn (int $id): ContentItem => new ContentItem($id, 'Item '.$id, 'About '.$id, $id === 7 ? 'https://x.test/i.jpg' : null, 'https://x.test/'.$id, new stdClass()), $campaign->getContentIds());
            }
        };
        $twig = new Environment(new ArrayLoader($templates));
        $subscriptions = new Subscriptions($stores, new SubscriptionMailer(new CountingMailer(), $twig, $provider), $urls, $provider, new NullLogger());

        return new CampaignRenderer($scope, $twig, $items, $provider, $subscriptions, $urls, new TrackingLinks(new TrackingSigner('k')));
    }

    private function campaign(): Campaign
    {
        return (new Campaign('May', 'News of May', 'fr', 'site_fr'))->edit('May', 'News of May', 'A preheader', 'fr', 'site_fr', Campaign::DEFAULT_TEMPLATE, "First paragraph.\n\nSecond <b>one</b>.", [7, 8]);
    }

    private const array PACKAGE = ['@MasiliaIbexaNewsletter/emails/newsletter/campaign.html.twig' => '<h1>{{ subject }}</h1>{% for p in intro_paragraphs %}<p>{{ p }}</p>{% endfor %}{% for i in items %}<a href="{{ i.url }}">{{ i.title }}</a>{{ i.summary }}{% endfor %}<a href="{{ unsubscribe_url }}">Leave {{ list_name }}</a>'];

    public function testTheMailIsMadeInTheScopeOfTheSiteaccessOfTheCampaignWithItsSenderAndItsContents(): void
    {
        $mail = $this->renderer(self::PACKAGE)->render($this->campaign());

        self::assertSame(['site_fr'], $this->scopes);
        self::assertSame(['News of May', 'news@example.org'], [$mail->subject, $mail->fromAddress]);
        self::assertStringContainsString('<p>First paragraph.</p><p>Second &lt;b&gt;one&lt;/b&gt;.</p>', $mail->html, 'the intro is text, escaped, in paragraphs');
        self::assertStringContainsString('<a href="https://x.test/7">Item 7</a>About 7', $mail->html);
        self::assertStringContainsString('Item 8', $mail->html);
    }

    public function testAPreviewHasNoPersonalLinkAndAPersonHasTheirOwnOnTheAddressOfTheSite(): void
    {
        $stores = new InMemoryStores();
        $ada = (new Subscriber())->setEmail('ada@example.org')->setListId('fr')->setConfirmed(true);
        $stores->add($ada);
        $renderer = $this->renderer(self::PACKAGE, ['masilia_ibexa_newsletter:base_url' => 'https://acme.test/fr/'], $stores);

        $preview = $renderer->render($this->campaign());
        $mine = $renderer->render($this->campaign(), $ada);

        self::assertSame(CampaignRenderer::PREVIEW_UNSUBSCRIBE, $preview->unsubscribeUrl);
        self::assertNotNull($ada->getConfirmationToken(), 'the person has a token now');
        self::assertSame('https://acme.test/fr/subscription/unsubscribe/'.$ada->getConfirmationToken().'?c=0', $mine->unsubscribeUrl);
        self::assertStringContainsString($mine->unsubscribeUrl, $mine->html);
        self::assertStringContainsString('Leave the Acme newsletter', $mine->html);
    }

    public function testWithoutABaseAddressTheRouterContextGivesTheAbsoluteAddress(): void
    {
        $stores = new InMemoryStores();
        $ada = (new Subscriber())->setEmail('ada@example.org')->setListId('fr')->setConfirmed(true);
        $stores->add($ada);

        $mine = $this->renderer(self::PACKAGE, [], $stores)->render($this->campaign(), $ada);

        self::assertStringStartsWith('https://request.test/subscription/unsubscribe/', $mine->unsubscribeUrl);
    }

    public function testTheTextVersionIsMadeOfTheHtmlUnlessThemeBringsItsOwn(): void
    {
        $made = $this->renderer(self::PACKAGE)->render($this->campaign());
        self::assertStringContainsString('Item 7 (https://x.test/7)', $made->text);

        $own = $this->renderer([
            '@ibexadesign/emails/newsletter/campaign.html.twig' => '<p>html {{ subject }}</p>',
            '@ibexadesign/emails/newsletter/campaign.txt.twig' => "  text {{ unsubscribe_url }}\n",
        ])->render($this->campaign());
        self::assertSame('text #unsubscribe-link-of-each-person', $own->text);
        self::assertSame('<p>html News of May</p>', $own->html);
    }

    public function testTheTemplateOfTheDesignComesBeforeTheOneOfThePackage(): void
    {
        $mail = $this->renderer(self::PACKAGE + ['@ibexadesign/emails/newsletter/campaign.html.twig' => 'THEME {{ subject }}'])->render($this->campaign());

        self::assertSame('THEME News of May', $mail->html);
    }

    public function testASiteWithoutASenderCannotMakeTheMail(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('site_fr');
        $this->renderer(self::PACKAGE, ['masilia_ibexa_newsletter:from_address' => ''])->render($this->campaign());
    }

    public function testTheParagraphsOfATextAreSplitOnBlankLines(): void
    {
        self::assertSame(['a', 'b c'], CampaignRenderer::paragraphs("a\n\n\n b c \r\n\r\n"));
        self::assertSame([], CampaignRenderer::paragraphs('  '));
        self::assertSame([], CampaignRenderer::paragraphs(null));
    }

    public function testNothingIsMeasuredUnlessTheSiteAllowsItAndTheCampaignAsksForItAndTheMailIsARealOne(): void
    {
        $stores = new InMemoryStores();
        $ada = (new Subscriber())->setEmail('ada@example.org')->setListId('fr')->setConfirmed(true);
        $stores->add($ada);
        $tracked = $this->campaign()->edit('May', 'News', null, 'fr', 'site_fr', Campaign::DEFAULT_TEMPLATE, null, [7], true);
        $untracked = $this->campaign();
        $on = ['masilia_ibexa_newsletter:tracking' => true, 'masilia_ibexa_newsletter:base_url' => 'https://acme.test'];

        $measured = $this->renderer(self::PACKAGE, $on, $stores)->render($tracked, $ada);
        self::assertStringContainsString('https://acme.test/newsletter/click/', $measured->html);
        self::assertStringContainsString('https://acme.test/newsletter/open/', $measured->html);
        self::assertStringNotContainsString('/newsletter/click/', $measured->text, 'the text version keeps the real addresses');
        self::assertStringContainsString('https://acme.test/subscription/unsubscribe/', $measured->html, 'the link that leaves is not rewritten');
        self::assertStringNotContainsString('/newsletter/click/'.explode('/subscription/unsubscribe/', $measured->unsubscribeUrl)[1], $measured->html);

        self::assertStringNotContainsString('/newsletter/', $this->renderer(self::PACKAGE, $on, $stores)->render($untracked, $ada)->html, 'the campaign did not ask');
        self::assertStringNotContainsString('/newsletter/click/', $this->renderer(self::PACKAGE, ['masilia_ibexa_newsletter:base_url' => 'https://acme.test'], $stores)->render($tracked, $ada)->html, 'the site did not allow it');
        self::assertStringNotContainsString('/newsletter/click/', $this->renderer(self::PACKAGE, $on, $stores)->render($tracked)->html, 'a preview is not counted');
    }

    public function testTheUnsubscribeLinkOfACampaignMailSaysWhichCampaign(): void
    {
        $stores = new InMemoryStores();
        $ada = (new Subscriber())->setEmail('ada@example.org')->setListId('fr')->setConfirmed(true);
        $stores->add($ada);
        $campaign = $this->campaign();
        (new ReflectionProperty(Campaign::class, 'id'))->setValue($campaign, 42);

        $mail = $this->renderer(self::PACKAGE, ['masilia_ibexa_newsletter:base_url' => 'https://acme.test'], $stores)->render($campaign, $ada);

        self::assertStringEndsWith('?c=42', $mail->unsubscribeUrl);
    }
}
