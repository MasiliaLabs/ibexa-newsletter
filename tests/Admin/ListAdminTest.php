<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Tests\Admin;

use Masilia\IbexaNewsletter\Admin\AdminError;
use Masilia\IbexaNewsletter\Admin\ListAdmin;
use Masilia\IbexaNewsletter\Persistence\DoctrineListStore;
use Masilia\IbexaNewsletter\Persistence\DoctrineSubscriberDirectory;
use Masilia\IbexaNewsletter\Persistence\Entity\Subscriber;
use Masilia\IbexaNewsletter\Tests\Support\FakeAccess;
use Masilia\IbexaNewsletter\Tests\Support\FakeSiteLists;
use Masilia\IbexaNewsletter\Tests\Support\TestDatabase;
use PHPUnit\Framework\TestCase;

final class ListAdminTest extends TestCase
{
    private ListAdmin $admin;

    protected function setUp(): void
    {
        $em = TestDatabase::entityManager();
        $this->admin = new ListAdmin(new DoctrineListStore($em), new DoctrineSubscriberDirectory($em), new FakeSiteLists(['site' => 'fr', 'site_fr' => 'fr']), new FakeAccess());
        $em->persist((new Subscriber())->setEmail('a@example.org')->setListId('fr')->setConfirmed(true));
        $em->persist((new Subscriber())->setEmail('b@example.org')->setListId('orphan'));
        $em->flush();
    }

    public function testAListIsMadeAndShownWithItsCountsAndTheListsThatOnlySubscribersNameAreShownToo(): void
    {
        $this->admin->create('fr', 'Newsletter FR', '  The French one  ');
        $rows = $this->admin->all();

        self::assertSame(['fr', 'orphan'], array_column($rows, 'identifier'));
        self::assertSame('The French one', $rows[0]['description']);
        self::assertSame(1, $rows[0]['counts']['confirmed']);
        self::assertSame(['site', 'site_fr'], $rows[0]['siteaccesses'], 'the sites that have this list');
        self::assertSame([], $rows[1]['siteaccesses']);
        self::assertSame('orphan', $rows[1]['name'], 'without a row, a list is named like its identifier');
        self::assertSame(1, $rows[1]['counts']['pending']);
    }

    public function testTheIdentifierAndTheNameAreChecked(): void
    {
        foreach ([['Not Valid', 'x'], ['-start', 'x'], ['', 'x'], ['ok', ''], [str_repeat('a', 65), 'x']] as [$identifier, $name]) {
            try {
                $this->admin->create($identifier, $name, null);
                self::fail('Refused.');
            } catch (AdminError $e) {
                self::assertSame(422, $e->status, $identifier.'/'.$name);
                self::assertNotSame([], $e->problems);
            }
        }
    }

    public function testTwoListsDoNotShareAnIdentifier(): void
    {
        $this->admin->create('fr', 'FR', null);

        try {
            $this->admin->create('fr', 'Again', null);
            self::fail('Refused.');
        } catch (AdminError $e) {
            self::assertSame(409, $e->status);
        }
    }

    public function testAListIsRenamedButNeverRenumbered(): void
    {
        $this->admin->create('fr', 'FR', 'old');
        $list = $this->admin->update('fr', ' Newsletter ', '');

        self::assertSame('fr', $list->getIdentifier());
        self::assertSame('Newsletter', $list->getName());
        self::assertNull($list->getDescription());

        $this->expectException(AdminError::class);
        $this->admin->update('nope', 'x', null);
    }

    public function testAListThatHasSubscribersIsNotDeletedAndAnEmptyOneIs(): void
    {
        $this->admin->create('fr', 'FR', null);
        $this->admin->create('empty', 'Empty', null);

        try {
            $this->admin->delete('fr');
            self::fail('Refused.');
        } catch (AdminError $e) {
            self::assertSame(409, $e->status);
            self::assertStringContainsString('1 subscriber', $e->getMessage());
        }

        $this->admin->delete('empty');
        self::assertSame(['fr', 'orphan'], array_column($this->admin->all(), 'identifier'));
    }
}
