<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Tests\Admin;

use Masilia\IbexaNewsletter\Admin\CsvExporter;
use Masilia\IbexaNewsletter\Persistence\Entity\Subscriber;
use PHPUnit\Framework\TestCase;

final class CsvExporterTest extends TestCase
{
    public function testTheHeaderThenALinePerSubscriber(): void
    {
        $ada = (new Subscriber())->setEmail('ada@example.org')->setName('Ada, "the first"')->setListId('fr')->setConfirmed(true);
        $ada->onPrePersist();

        $lines = iterator_to_array((new CsvExporter())->lines([$ada]), false);

        self::assertSame("email,name,list,status,subscribed_at,source\n", $lines[0]);
        self::assertStringStartsWith('ada@example.org,"Ada, ""the first""",fr,confirmed,', $lines[1]);
        self::assertStringEndsWith(",form\n", $lines[1]);
    }

    public function testACellAThatASpreadsheetWouldRunIsWrittenAsText(): void
    {
        foreach (['=HYPERLINK("http://x")', '+1', '-2', '@SUM(A1)', "\tcmd"] as $cell) {
            self::assertSame("'".$cell, CsvExporter::safe($cell));
        }
        self::assertSame('Ada', CsvExporter::safe('Ada'));
        self::assertSame('', CsvExporter::safe(''));

        $bad = (new Subscriber())->setEmail('x@example.org')->setName('=cmd|calc');
        $bad->onPrePersist();
        $lines = iterator_to_array((new CsvExporter())->lines([$bad]), false);

        self::assertStringContainsString("'=cmd|calc", $lines[1]);
    }

    public function testNothingToExportIsTheHeaderOnly(): void
    {
        self::assertCount(1, iterator_to_array((new CsvExporter())->lines([]), false));
    }
}
