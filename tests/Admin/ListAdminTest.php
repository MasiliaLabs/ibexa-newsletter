<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Tests\Admin;

use Ibexa\Contracts\Core\Repository\ContentService;
use Masilia\IbexaNewsletter\Admin\AdminError;
use Masilia\IbexaNewsletter\Admin\ListAdmin;
use Masilia\IbexaNewsletter\Persistence\Entity\Subscriber;
use Masilia\IbexaNewsletter\Tests\Support\CampaignWorld;
use PHPUnit\Framework\TestCase;

final class ListAdminTest extends TestCase
{
    private ListAdmin $admin;

    private CampaignWorld $world;

    protected function setUp(): void
    {
        $this->world = new CampaignWorld($this->createStub(ContentService::class), 1000, null, ['site' => 'fr', 'site_fr' => 'fr', 'africa' => 'africa'], ['site' => 'default', 'site_fr' => 'default', 'africa' => 'default']);
        $em = $this->world->em;
        $em->getConnection()->executeStatement('DELETE FROM masilia_newsletter_list');
        $this->admin = $this->world->listAdmin();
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

    public function testASiteaccessIsGivenToAListAndLeavesTheOneItHad(): void
    {
        $this->admin->create('fr', 'FR', null);
        $this->admin->create('africa', 'Africa', null);

        self::assertSame(['site', 'site_fr'], $this->admin->linkSites('fr', ['site', 'site_fr', 'site']));
        self::assertSame(['site_fr', 'africa'], $this->admin->linkSites('africa', ['site_fr', 'africa']), 'site_fr moves to the other list');
        self::assertSame('africa', $this->world->links->listOf('site_fr'));
        self::assertSame('fr', $this->world->links->listOf('site'));
        self::assertSame([], $this->admin->linkSites('fr', []), 'a list can let all its sites go');
        self::assertNull($this->world->links->listOf('site'));
    }

    public function testASiteCannotLeaveTheListItsSettingsNameBecauseItWouldComeBack(): void
    {
        $w = new CampaignWorld($this->createStub(ContentService::class), 1000, null, ['site' => 'fr', 'site_fr' => 'fr', 'africa' => 'africa']);
        $w->em->getConnection()->executeStatement('DELETE FROM masilia_newsletter_list');
        $w->lists->ensure('fr', 'FR');
        $admin = $w->listAdmin();

        try {
            $admin->linkSites('fr', ['site']);
            self::fail('site_fr would come back.');
        } catch (AdminError $e) {
            self::assertSame(422, $e->status);
            self::assertSame(['siteaccesses'], array_column($e->problems, 'path'));
            self::assertStringContainsString('"site_fr" cannot leave "fr"', $e->problems[0]['message']);
            self::assertStringContainsString('Give it to another list instead', $e->problems[0]['message']);
        }
        self::assertNull($w->links->listOf('site_fr'), 'nothing was written');
        self::assertSame(['site', 'site_fr'], $admin->linkSites('fr', ['site', 'site_fr']), 'keeping them is fine');
    }

    public function testASiteaccessThatIsNotASiteAndAListThatIsNotThereAreRefused(): void
    {
        $this->admin->create('fr', 'FR', null);

        try {
            $this->admin->linkSites('fr', ['site', 'admin']);
            self::fail('Refused.');
        } catch (AdminError $e) {
            self::assertSame(422, $e->status);
            self::assertSame(['siteaccesses'], array_column($e->problems, 'path'));
        }
        self::assertNull($this->world->links->listOf('site'), 'nothing was linked');

        $this->expectException(AdminError::class);
        $this->admin->linkSites('nope', ['site']);
    }

    public function testTheSitesAreOfferedWithTheirLanguagesAndADeletedListLetsItsSitesGo(): void
    {
        $this->admin->create('empty', 'Empty', null);
        $this->admin->linkSites('empty', ['africa']);

        self::assertSame(['africa', 'site', 'site_fr'], array_merge(...array_column($this->admin->catalog(), 'siteaccesses')));
        $this->admin->delete('empty');
        self::assertNull($this->world->links->listOf('africa'));
    }

    public function testARoleLimitedToASiteMayOnlyMoveItsOwnSitesOnToListsItCovers(): void
    {
        $w = new CampaignWorld($this->createStub(ContentService::class), 1000, null, ['site' => 'fr', 'africa' => 'africa']);
        $w->em->getConnection()->executeStatement('DELETE FROM masilia_newsletter_list');
        $w->lists->ensure('fr', 'FR');
        $w->lists->ensure('africa', 'Africa');
        $limited = $w->listAdmin(new \Masilia\IbexaNewsletter\Tests\Support\FakeAccess(['site'], $w->sites));

        self::assertSame(['site'], array_merge(...array_column($limited->catalog(), 'siteaccesses')), 'only the sites it covers are offered');
        self::assertSame(['site'], $limited->linkSites('fr', ['site']));
        try {
            $limited->linkSites('fr', ['site', 'africa']);
            self::fail('A site it does not cover.');
        } catch (AdminError $e) {
            self::assertSame(403, $e->status);
        }
        try {
            $limited->linkSites('africa', ['site']);
            self::fail('A list it does not cover.');
        } catch (AdminError $e) {
            self::assertSame(403, $e->status);
        }
    }

    public function testTheListsOfASiteAreTheOnesItsSiteaccessesHave(): void
    {
        self::assertSame(['fr'], $this->admin->listsOfSite('site_fr'));
        self::assertSame(['africa'], $this->admin->listsOfSite('africa'));
        self::assertSame([], $this->admin->listsOfSite('nope'));
    }
}
