<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Tests\Admin;

use Masilia\IbexaNewsletter\Admin\AdminError;
use Masilia\IbexaNewsletter\Admin\CsvImporter;
use Masilia\IbexaNewsletter\Persistence\Entity\Subscriber;
use Masilia\IbexaNewsletter\Subscription\SubscriberStatus;
use Masilia\IbexaNewsletter\Tests\Support\InMemoryStores;
use PHPUnit\Framework\TestCase;

final class CsvImporterTest extends TestCase
{
    private InMemoryStores $stores;

    private CsvImporter $importer;

    protected function setUp(): void
    {
        $this->stores = new InMemoryStores();
        $this->stores->ensure('fr', 'Newsletter FR');
        $this->importer = new CsvImporter($this->stores, $this->stores, $this->stores);
    }

    private const string FILE = "email,name\nada@example.org,Ada\nBOB@Example.org, Bob \nnot-an-address,Nobody\n,Empty\nada@example.org,Ada again\n\ncarol@example.org,\n";

    public function testAPreviewSaysWhatTheFileHoldsAndKeepsNothing(): void
    {
        $report = $this->importer->preview(self::FILE, 'fr');

        self::assertSame(6, $report->rows, 'the empty line is not a line');
        self::assertSame(3, $report->valid);
        self::assertSame(1, $report->duplicates);
        self::assertSame([['row' => 4, 'email' => 'not-an-address', 'reason' => 'not an email address'], ['row' => 5, 'email' => '', 'reason' => 'no address']], $report->invalid);
        self::assertFalse($report->written);
        self::assertSame([], $this->stores->subscribers);
        self::assertSame([], $this->stores->consents);
    }

    public function testWithoutTheAttestationThePeopleArePendingAndTheirProofSaysSo(): void
    {
        $report = $this->importer->import(self::FILE, 'fr', attested: false);

        self::assertSame(3, $report->created);
        $bob = $this->stores->byEmail('bob@example.org', 'fr');
        self::assertInstanceOf(Subscriber::class, $bob);
        self::assertSame('Bob', $bob->getName(), 'the address is in lower case and the name is trimmed');
        self::assertSame(SubscriberStatus::Pending, $bob->getStatus());
        self::assertSame('import', $bob->getSource());
        self::assertNotNull($bob->getConfirmationToken(), 'a confirmation can be asked for');
        self::assertCount(3, $this->stores->consents);
        self::assertSame('import', $this->stores->consents[0]->getVersion());
        self::assertStringContainsString('still to confirm', $this->stores->consents[0]->getText());
    }

    public function testWithTheAttestationThePeopleAreConfirmedAndTheProofSaysThat(): void
    {
        $this->importer->import(self::FILE, 'fr', attested: true);

        $ada = $this->stores->byEmail('ada@example.org', 'fr');
        self::assertSame(SubscriberStatus::Confirmed, $ada?->getStatus());
        self::assertStringContainsString('attests the consent', $this->stores->consents[0]->getText());
    }

    public function testWhoIsInTheListAlreadyIsLeftAsTheyAre(): void
    {
        $this->importer->import("email\nada@example.org\n", 'fr', attested: false);
        $ada = $this->stores->byEmail('ada@example.org', 'fr');
        $ada?->setName('Kept')->setConfirmed(true);

        $report = $this->importer->import(self::FILE, 'fr', attested: false);

        self::assertSame(1, $report->existing);
        self::assertSame(2, $report->created);
        self::assertSame('Kept', $this->stores->byEmail('ada@example.org', 'fr')?->getName());
        self::assertSame(SubscriberStatus::Confirmed, $this->stores->byEmail('ada@example.org', 'fr')?->getStatus());
    }

    public function testASemicolonOrATabSeparatesAsWellAsAComma(): void
    {
        self::assertSame(2, $this->importer->preview("Email;Name\nada@example.org;Ada\nbob@example.org;Bob\n", 'fr')->valid);
        self::assertSame(2, $this->importer->preview("email\tname\nada@example.org\tAda\nbob@example.org\tBob\n", 'fr')->valid);
        self::assertSame(1, $this->importer->preview("\xEF\xBB\xBFemail,name\r\nada@example.org,\"Ada, the first\"\r\n", 'fr')->valid, 'a byte order mark and a quoted comma');
    }

    public function testAFileThatCannotBeUsedIsRefusedWithAReason(): void
    {
        foreach ([['', 'no line'], ["name\nAda\n", 'column "email"'], [str_repeat('x', CsvImporter::MAX_BYTES + 1), 'too big']] as [$csv, $reason]) {
            try {
                $this->importer->preview($csv, 'fr');
                self::fail('The file should be refused.');
            } catch (AdminError $e) {
                self::assertSame(422, $e->status);
                self::assertStringContainsString($reason, $e->getMessage());
            }
        }

        try {
            $this->importer->preview("email\nada@example.org\n", 'nope');
            self::fail('An unknown list should be refused.');
        } catch (AdminError $e) {
            self::assertSame(404, $e->status);
        }
    }
}
