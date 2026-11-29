<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Tests\Campaign;

use DOMDocument;
use Masilia\IbexaNewsletter\Campaign\ItemText;
use PHPUnit\Framework\TestCase;

final class ItemTextTest extends TestCase
{
    public function testTheNamesOfAListAreTrimmedAndNoneIsEmpty(): void
    {
        self::assertSame(['summary', 'intro'], ItemText::names(' summary , intro,, '));
        self::assertSame([], ItemText::names(''));
    }

    public function testAFieldValueBecomesPlainText(): void
    {
        $xml = new DOMDocument();
        $xml->loadXML('<section><para>Hello <emphasis>big</emphasis>   world</para></section>');

        self::assertSame('Hello big world', ItemText::fromValue($xml));
        self::assertSame('Hello big world', ItemText::fromValue((object) ['xml' => $xml]));
        self::assertSame('Fish & chips', ItemText::fromValue("<p>Fish &amp;\n chips</p>"));
        self::assertSame('', ItemText::fromValue(null));
        self::assertSame('', ItemText::fromValue(['x']));
    }

    public function testTheFirstFieldThatHasWordsWinsInTheOrderOfTheNames(): void
    {
        $fields = ['summary' => '  ', 'intro' => 'The intro', 'description' => 'Not me'];

        self::assertSame('The intro', ItemText::firstFilled($fields, ['summary', 'missing', 'intro', 'description']));
        self::assertNull(ItemText::firstFilled($fields, ['summary', 'missing']));
    }

    public function testALongTextIsCutAtAWordWithAnEllipsis(): void
    {
        self::assertSame('Short', ItemText::shorten('Short', 10));
        self::assertSame('one two…', ItemText::shorten('one two three four', 10));
        self::assertSame('abcdefghij…', ItemText::shorten('abcdefghijklmnop', 10), 'no space to cut at: cut in the word');
    }
}
