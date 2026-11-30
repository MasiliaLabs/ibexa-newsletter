<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Tests\Settings;

use Masilia\IbexaNewsletter\Settings\MailTokens;
use PHPUnit\Framework\TestCase;

/** What a site says about its look is checked: nothing that is not a colour, a font list, a radius or an https address gets into a style. */
final class MailTokensTest extends TestCase
{
    public function testWithoutAnythingSaidTheTokensAreTheNeutralOnes(): void
    {
        $tokens = MailTokens::fromValues([]);

        self::assertSame(MailTokens::PRIMARY, $tokens->primary);
        self::assertSame(MailTokens::PRIMARY, $tokens->link, 'the links wear the brand colour unless the site says another');
        self::assertNull($tokens->logoUrl);
        self::assertEquals(new MailTokens(), $tokens);
    }

    public function testASiteChangesOneTokenAndKeepsTheRest(): void
    {
        $tokens = MailTokens::fromValues(['primary' => '#0A7B5C', 'radius' => 12]);

        self::assertSame('#0a7b5c', $tokens->primary);
        self::assertSame('#0a7b5c', $tokens->link, 'the link follows the new brand colour');
        self::assertSame('12px', $tokens->radius);
        self::assertSame(MailTokens::TEXT, $tokens->text);
    }

    public function testALinkOfItsOwnComesBeforeTheBrandColour(): void
    {
        self::assertSame('#c00', MailTokens::fromValues(['primary' => '#111111', 'link' => '#C00'])->link);
    }

    /** @return iterable<string, array{string, mixed}> */
    public static function invalid(): iterable
    {
        yield 'a colour name' => ['primary', 'red'];
        yield 'a colour with a style injected' => ['primary', '#fff;background:url(//evil)'];
        yield 'a colour as an array' => ['text', ['#000']];
        yield 'a font with a quote' => ['font_family', 'Arial"; color: red'];
        yield 'a font with a parenthesis' => ['font_family', 'url(evil)'];
        yield 'a radius that is too big' => ['radius', '99'];
        yield 'a radius that is not a number' => ['radius', '1em'];
        yield 'a logo over http' => ['logo_url', 'http://example.org/logo.png'];
        yield 'a logo that closes the attribute' => ['logo_url', 'https://example.org/a.png" onerror="x'];
        yield 'a logo as a data address' => ['logo_url', 'data:image/png;base64,AAAA'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('invalid')]
    public function testAValueThatIsNotSafeFallsBackToTheDefault(string $name, mixed $value): void
    {
        $default = MailTokens::fromValues([]);
        $tokens = MailTokens::fromValues([$name => $value]);

        self::assertEquals($default, $tokens, $name);
    }

    public function testAHttpsLogoIsKept(): void
    {
        self::assertSame('https://example.org/img/logo.png?v=2', MailTokens::fromValues(['logo_url' => ' https://example.org/img/logo.png?v=2 '])->logoUrl);
    }
}
