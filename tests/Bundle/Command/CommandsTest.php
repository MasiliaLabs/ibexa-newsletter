<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Tests\Bundle\Command;

use Masilia\Bundle\IbexaNewsletter\Command\EraseSubscriberCommand;
use Masilia\Bundle\IbexaNewsletter\Command\ExportSubscriberCommand;
use Masilia\Bundle\IbexaNewsletter\Command\PurgePendingCommand;
use Masilia\IbexaNewsletter\Persistence\DoctrineConsentStore;
use Masilia\IbexaNewsletter\Persistence\DoctrineErasureStore;
use Masilia\IbexaNewsletter\Persistence\DoctrineSubscriberDirectory;
use Masilia\IbexaNewsletter\Persistence\Entity\Subscriber;
use Masilia\IbexaNewsletter\Privacy\PendingPurge;
use Masilia\IbexaNewsletter\Privacy\SubscriberDataExport;
use Masilia\IbexaNewsletter\Privacy\SubscriberEraser;
use Masilia\IbexaNewsletter\Tests\Support\TestDatabase;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

final class CommandsTest extends TestCase
{
    private DoctrineSubscriberDirectory $directory;

    private DoctrineConsentStore $consents;

    private SubscriberEraser $eraser;

    protected function setUp(): void
    {
        $em = TestDatabase::entityManager();
        $this->directory = new DoctrineSubscriberDirectory($em);
        $this->consents = new DoctrineConsentStore($em);
        $this->eraser = new SubscriberEraser($this->directory, $this->consents, new DoctrineErasureStore($em));
        foreach (['fr', 'en'] as $list) {
            $subscriber = (new Subscriber())->setEmail('Ada@Example.org')->setListId($list);
            $em->persist($subscriber);
            $em->flush();
            $this->consents->record($subscriber, 'I agree', '1', null, 'form');
        }
    }

    public function testTheDataOfAPersonIsPrintedForEveryListWhateverTheCaseOfTheAddress(): void
    {
        $tester = new CommandTester(new ExportSubscriberCommand($this->directory, new SubscriberDataExport($this->consents)));

        self::assertSame(Command::SUCCESS, $tester->execute(['email' => 'ada@example.ORG']));
        $data = json_decode($tester->getDisplay(), true, 512, JSON_THROW_ON_ERROR);
        self::assertCount(2, $data);
        self::assertSame(['en', 'fr'], [$data[1]['subscriber']['list'], $data[0]['subscriber']['list']]);

        self::assertSame(Command::FAILURE, $tester->execute(['email' => 'nobody@example.org']));
    }

    public function testErasingNeedsForceWithoutATerminalAndErasesEveryListWithIt(): void
    {
        $tester = new CommandTester(new EraseSubscriberCommand($this->directory, $this->eraser));

        self::assertSame(Command::FAILURE, $tester->execute(['email' => 'ada@example.org'], ['interactive' => false]));
        self::assertCount(2, $this->directory->byEmail('ada@example.org'));

        self::assertSame(Command::SUCCESS, $tester->execute(['email' => 'ada@example.org', '--force' => true], ['interactive' => false]));
        self::assertSame([], $this->directory->byEmail('ada@example.org'));
        self::assertSame(Command::FAILURE, $tester->execute(['email' => 'ada@example.org', '--force' => true]));
    }

    public function testAnsweringNoToTheQuestionErasesNothing(): void
    {
        $tester = new CommandTester(new EraseSubscriberCommand($this->directory, $this->eraser));
        $tester->setInputs(['no']);

        self::assertSame(Command::SUCCESS, $tester->execute(['email' => 'ada@example.org']));
        self::assertCount(2, $this->directory->byEmail('ada@example.org'));
    }

    public function testThePurgeChecksItsDaysAndSaysWhatItDid(): void
    {
        $tester = new CommandTester(new PurgePendingCommand(new PendingPurge($this->directory, $this->eraser)));

        self::assertSame(Command::INVALID, $tester->execute(['--days' => 'abc']));
        self::assertSame(Command::INVALID, $tester->execute(['--days' => '0']));
        self::assertSame(Command::SUCCESS, $tester->execute(['--days' => '30', '--dry-run' => true]));
        self::assertStringContainsString('0 pending subscription(s) older than 30 days would be erased.', $tester->getDisplay());
    }
}
