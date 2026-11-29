<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Tests\Campaign;

use Masilia\IbexaNewsletter\Campaign\HtmlToText;
use PHPUnit\Framework\TestCase;

final class HtmlToTextTest extends TestCase
{
    public function testALinkKeepsWhereItGoesUnlessItsTextIsTheAddress(): void
    {
        self::assertSame('Read more (https://x.test/a?b=1&c=2)', HtmlToText::convert('<a href="https://x.test/a?b=1&amp;c=2">Read more</a>'));
        self::assertSame('https://x.test', HtmlToText::convert('<a href="https://x.test">https://x.test</a>'));
        self::assertSame('Top', HtmlToText::convert('<a href="#top">Top</a>'));
    }

    public function testBlocksAndBreaksBecomeLinesAndListsBecomeDashes(): void
    {
        $text = HtmlToText::convert('<h1>Title</h1><p>One<br>two</p><ul><li>a</li><li>b</li></ul>');

        self::assertSame("Title\n\nOne\ntwo\n\n- a\n- b", $text);
    }

    public function testWhatIsNotTextIsDroppedAndEntitiesAreDecoded(): void
    {
        $text = HtmlToText::convert('<html><head><title>T</title><style>p{color:red}</style></head><body><p>Caf&eacute; &amp; co&nbsp;!</p><script>alert(1)</script></body></html>');

        self::assertSame('Café & co !', $text);
    }

    public function testWhatTheMailClientHidesIsNotInTheTextEither(): void
    {
        self::assertSame('Hello', HtmlToText::convert('<div style="display:none;max-height:0">A preheader</div><p>Hello</p>'));
        self::assertSame('Shown', HtmlToText::convert("<span style='color:red; display: none'>Hidden</span>Shown"));
    }
}
