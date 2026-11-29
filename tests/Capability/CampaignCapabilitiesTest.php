<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Tests\Capability;

use Ibexa\Contracts\Core\Repository\ContentService;
use Masilia\Contracts\IbexaAi\Os\Capability;
use Masilia\Contracts\IbexaAi\Os\Risk;
use Masilia\IbexaNewsletter\Admin\ListAdmin;
use Masilia\IbexaNewsletter\Campaign\CampaignStatus;
use Masilia\IbexaNewsletter\Campaign\Message\SendCampaign;
use Masilia\IbexaNewsletter\Capability\CampaignDraftCapability;
use Masilia\IbexaNewsletter\Capability\CampaignPreviewCapability;
use Masilia\IbexaNewsletter\Capability\CampaignReportCapability;
use Masilia\IbexaNewsletter\Capability\CampaignSendCapability;
use Masilia\IbexaNewsletter\Capability\CampaignTestSendCapability;
use Masilia\IbexaNewsletter\Capability\ListsListCapability;
use Masilia\IbexaNewsletter\Capability\SubscribersCountCapability;
use Masilia\IbexaNewsletter\Persistence\DoctrineSubscriberDirectory;
use Masilia\IbexaNewsletter\Skill\NewsletterSkill;
use Masilia\IbexaNewsletter\Tests\Support\CampaignWorld;
use Masilia\IbexaNewsletter\Tests\Support\FakeAccess;
use Masilia\IbexaNewsletter\Tests\Support\FakeSiteLists;
use PHPUnit\Framework\TestCase;

/** The assistant's way to the campaigns: what each capability reads or writes, its tier, and what it refuses. */
final class CampaignCapabilitiesTest extends TestCase
{
    private CampaignWorld $world;

    protected function setUp(): void
    {
        $this->world = new CampaignWorld($this->createStub(ContentService::class));
    }

    /** @return array<string, mixed> */
    private static function draft(): array
    {
        return ['name' => 'May', 'subject' => 'News of May', 'list' => 'fr', 'siteaccess' => 'site_fr', 'intro' => 'Hello', 'content_ids' => [3, 4]];
    }

    private function draftId(): int
    {
        return (int) (new CampaignDraftCapability($this->world->admin))->execute(self::draft())->data['campaign'];
    }

    /** @return list<Capability> */
    private function all(): array
    {
        $lists = new ListAdmin($this->world->lists, new DoctrineSubscriberDirectory($this->world->em), new FakeSiteLists(), new FakeAccess());

        return [
            new ListsListCapability($lists), new SubscribersCountCapability($lists),
            new CampaignDraftCapability($this->world->admin), new CampaignPreviewCapability($this->world->admin),
            new CampaignTestSendCapability($this->world->admin), new CampaignSendCapability($this->world->admin),
            new CampaignReportCapability($this->world->admin, $this->world->dashboard),
        ];
    }

    public function testEachCapabilityHasItsTierAndTheCampaignOnesNeedThePolicySend(): void
    {
        $tiers = [];
        foreach ($this->all() as $capability) {
            $tiers[$capability->name()] = $capability->risk();
            self::assertNotSame([], $capability->requires(), $capability->name());
            self::assertSame('masilia_newsletter', $capability->requires()[0][0]);
            self::assertSame('object', $capability->inputSchema()['type']);
        }

        self::assertSame([
            'newsletter.lists.list' => Risk::READ,
            'newsletter.subscribers.count' => Risk::READ,
            'newsletter.campaign.draft' => Risk::WRITE,
            'newsletter.campaign.preview' => Risk::READ,
            'newsletter.campaign.test_send' => Risk::WRITE,
            'newsletter.campaign.send' => Risk::DESTRUCTIVE,
            'newsletter.campaign.report' => Risk::READ,
        ], $tiers);
        foreach ($this->all() as $capability) {
            if (str_starts_with($capability->name(), 'newsletter.campaign.')) {
                self::assertSame([['masilia_newsletter', 'send']], $capability->requires(), $capability->name());
            }
        }
    }

    public function testTheSkillTellsTheAssistantAboutEveryCapabilityOfThePackage(): void
    {
        $skill = (new NewsletterSkill())->instructions();
        foreach ($this->all() as $capability) {
            self::assertStringContainsString($capability->name(), $skill);
        }
        self::assertStringContainsString('newsletter.subscribers.list', $skill);
        self::assertStringContainsString('cannot be undone', $skill);
    }

    public function testTheListsAndTheCountsAreNumbersOnly(): void
    {
        $this->world->confirmed('a@example.org');
        $this->world->confirmed('b@example.org');
        $lists = new ListAdmin($this->world->lists, new DoctrineSubscriberDirectory($this->world->em), new FakeSiteLists(), new FakeAccess());

        $all = (new ListsListCapability($lists))->execute([]);
        $count = (new SubscribersCountCapability($lists))->execute(['list' => 'fr']);

        self::assertSame('fr', $all->data['lists'][0]['identifier']);
        self::assertSame(2, $count->data['counts']['confirmed']);
        self::assertStringNotContainsString('@example.org', (string) json_encode([$all->data, $count->data]));
        self::assertSame('There is no list "nope": see newsletter.lists.list.', (new SubscribersCountCapability($lists))->validate(['list' => 'nope']));
        self::assertNull((new SubscribersCountCapability($lists))->validate([]));
    }

    public function testADraftIsMadeAndNothingIsSentAndAWrongOneSaysWhichFieldsAreWrong(): void
    {
        $capability = new CampaignDraftCapability($this->world->admin);

        $ok = $capability->execute(self::draft());

        self::assertTrue($ok->success);
        self::assertSame('draft', $ok->data['status']);
        self::assertSame(0, $this->world->mailer->sent);
        self::assertSame([], $this->world->bus->dispatched);

        $bad = $capability->execute(['name' => '', 'subject' => '', 'list' => 'nope', 'siteaccess' => 'admin']);
        self::assertFalse($bad->success);
        self::assertStringContainsString('subject:', $bad->message);
        self::assertSame(['name', 'subject', 'siteaccess'], array_column($bad->data['problems'], 'path'));
        self::assertSame(Risk::WRITE, $capability->risk());
        self::assertSame('Write a newsletter draft', $capability->preview(self::draft())->title);
    }

    public function testThePreviewGivesTheMailAndTheNumberOfPeopleWithoutSendingAnything(): void
    {
        $this->world->confirmed('a@example.org');
        $id = $this->draftId();

        $answer = (new CampaignPreviewCapability($this->world->admin))->execute(['campaign' => $id]);

        self::assertTrue($answer->success);
        self::assertSame(['News of May', 'news@example.org', 1], [$answer->data['subject'], $answer->data['from'], $answer->data['recipients']]);
        self::assertStringContainsString('News of May', $answer->data['text']);
        self::assertSame(0, $this->world->mailer->sent);
        self::assertFalse((new CampaignPreviewCapability($this->world->admin))->execute(['campaign' => 999])->success);
        self::assertSame($id, (new CampaignPreviewCapability($this->world->admin))->execute(['campaign' => (string) $id])->data['campaign'], 'a number given as text is read');
    }

    public function testATestGoesToTheAddressesAndABadOneIsRefused(): void
    {
        $id = $this->draftId();
        $capability = new CampaignTestSendCapability($this->world->admin);

        self::assertSame(['sent' => 2], $capability->execute(['campaign' => $id, 'addresses' => ['me@example.org', 'you@example.org']])->data);
        self::assertFalse($capability->execute(['campaign' => $id, 'addresses' => ['nope']])->success);
        self::assertSame(2, $this->world->mailer->sent);
        self::assertStringContainsString('me@example.org', $capability->preview(['campaign' => $id, 'addresses' => ['me@example.org']])->rows[1][1]);
    }

    public function testSendingIsTheHighestTierAndTheCardSaysHowManyPeople(): void
    {
        $this->world->confirmed('a@example.org');
        $this->world->confirmed('b@example.org');
        $id = $this->draftId();
        $capability = new CampaignSendCapability($this->world->admin);

        self::assertSame(Risk::DESTRUCTIVE, $capability->risk());
        $card = $capability->preview(['campaign' => $id, 'recipients' => 2]);
        self::assertContains(['Goes to', '2 people'], $card->rows);
        self::assertStringContainsString('2 people will get this mail', implode(' ', $card->notes));
        self::assertStringContainsString('cannot be undone', $card->toApprovalText(Risk::DESTRUCTIVE));
    }

    public function testASendIsRefusedBeforeApprovalWhenTheNumberIsNotTheListsOrNobodyIsThereOrItIsOver(): void
    {
        $capability = new CampaignSendCapability($this->world->admin);
        $id = $this->draftId();

        self::assertStringContainsString('nobody to send to', (string) $capability->validate(['campaign' => $id, 'recipients' => 0]));

        $this->world->confirmed('a@example.org');
        self::assertStringContainsString('1 people now, not 5', (string) $capability->validate(['campaign' => $id, 'recipients' => 5]));
        self::assertNull($capability->validate(['campaign' => $id, 'recipients' => 1]));
        self::assertStringContainsString('There is no campaign 999', (string) $capability->validate(['campaign' => 999, 'recipients' => 1]));

        $capability->execute(['campaign' => $id, 'recipients' => 1]);
        self::assertStringContainsString('cannot be sent', (string) $capability->validate(['campaign' => $id, 'recipients' => 1]));
    }

    public function testApprovedSendQueuesTheCampaignAndAStaleNumberStillSendsNothing(): void
    {
        $this->world->confirmed('a@example.org');
        $id = $this->draftId();
        $capability = new CampaignSendCapability($this->world->admin);

        $stale = $capability->execute(['campaign' => $id, 'recipients' => 9]);
        self::assertFalse($stale->success);
        self::assertSame([], $this->world->bus->dispatched);

        $sent = $capability->execute(['campaign' => $id, 'recipients' => 1]);
        self::assertTrue($sent->success);
        self::assertSame(CampaignStatus::Sending->value, $sent->data['status']);
        self::assertInstanceOf(SendCampaign::class, $this->world->bus->messages()[0]);
    }

    public function testABigListIsSentWithTheNameTheApprovalStandsFor(): void
    {
        $world = new CampaignWorld($this->createStub(ContentService::class), confirmAbove: 1);
        $world->confirmed('a@example.org');
        $world->confirmed('b@example.org');
        $id = (int) (new CampaignDraftCapability($world->admin))->execute(self::draft())->data['campaign'];

        $sent = (new CampaignSendCapability($world->admin))->execute(['campaign' => $id, 'recipients' => 2]);

        self::assertTrue($sent->success, $sent->message);
    }

    public function testTheReportListsTheCampaignsOrGivesTheNumbersOfOne(): void
    {
        $id = $this->draftId();
        $capability = new CampaignReportCapability($this->world->admin, $this->world->dashboard);

        $all = $capability->execute([]);
        self::assertSame([['campaign' => $id, 'name' => 'May', 'subject' => 'News of May', 'status' => 'draft', 'list' => 'fr']], $all->data['campaigns']);

        $one = $capability->execute(['campaign' => $id]);
        self::assertSame(0, $one->data['mails']['sent']);
        self::assertStringNotContainsString('@', (string) json_encode($one->data), 'no address');
        self::assertFalse($capability->execute(['campaign' => 999])->success);
    }
}
