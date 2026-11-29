<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Tests\Admin;

use Ibexa\Contracts\Core\Repository\ContentService;
use Masilia\IbexaNewsletter\Admin\AdminError;
use Masilia\IbexaNewsletter\Campaign\CampaignStatus;
use Masilia\IbexaNewsletter\Campaign\Message\SendCampaign;
use Masilia\IbexaNewsletter\Tests\Support\CampaignWorld;
use PHPUnit\Framework\TestCase;

final class CampaignAdminTest extends TestCase
{
    private function world(int $confirmAbove = 1000): CampaignWorld
    {
        return new CampaignWorld($this->createStub(ContentService::class), $confirmAbove);
    }

    private function refused(callable $call, int $status): AdminError
    {
        try {
            $call();
            self::fail('Refused.');
        } catch (AdminError $e) {
            self::assertSame($status, $e->status, $e->getMessage());

            return $e;
        }
    }

    public function testACampaignIsMadeFromACheckedFormAndTheContentsAreCleaned(): void
    {
        $world = $this->world();

        $campaign = $world->admin->create(CampaignWorld::valid());

        self::assertSame(CampaignStatus::Draft, $campaign->getStatus());
        self::assertSame([3, 4], $campaign->getContentIds(), 'numbers only, once each, in order');
        self::assertSame('Hello.'."\n\n".'Bye.', $campaign->getIntro());
        $view = $world->admin->view($campaign);
        self::assertSame(['#3', '#4'], array_column($view['contents'], 'name'), 'a content that cannot be read is shown by its number');
        self::assertTrue($view['editable']);
    }

    public function testEveryFieldThatIsWrongIsSaidWithItsPath(): void
    {
        $world = $this->world();
        $bad = ['name' => ' ', 'subject' => str_repeat('x', 256), 'list' => 'nope', 'siteaccess' => 'admin', 'template' => '../../etc/passwd', 'intro' => str_repeat('x', 5001)];

        $error = $this->refused(static fn () => $world->admin->create($bad), 422);

        self::assertSame(['name', 'subject', 'siteaccess', 'template', 'intro'], array_column($error->problems, 'path'), 'the list is the site\'s: with no valid site there is none to refuse');
    }

    public function testACampaignGoesToTheListOfItsSiteAndAnotherListIsRefused(): void
    {
        $world = $this->world();
        $world->lists->ensure('en', 'EN');

        $derived = $world->admin->create(['list' => ''] + CampaignWorld::valid());
        self::assertSame('fr', $derived->getListId(), 'the list is not chosen: it is the site\'s');
        self::assertSame('fr', $world->admin->create(['list' => 'fr'] + CampaignWorld::valid())->getListId());

        $error = $this->refused(static fn () => $world->admin->create(['list' => 'en'] + CampaignWorld::valid()), 422);
        self::assertSame(['list'], array_column($error->problems, 'path'));
        self::assertStringContainsString('The list of this site is "fr"', $error->problems[0]['message']);
    }

    public function testASitesListIsMadeWhenNobodyHasSubscribedToItYet(): void
    {
        $world = $this->world();
        $world->em->getConnection()->executeStatement('DELETE FROM masilia_newsletter_list');

        $world->admin->create(CampaignWorld::valid());

        self::assertNotNull($world->lists->byIdentifier('fr'));
    }

    public function testTheSitesAreOfferedWithTheirList(): void
    {
        self::assertSame([['name' => 'site', 'list' => 'fr'], ['name' => 'site_fr', 'list' => 'fr']], $this->world()->admin->sites());
    }

    public function testTheTemplateStaysUnderEmailsAndEndsInHtmlTwig(): void
    {
        $world = $this->world();
        foreach (['emails/../secret.html.twig', '/etc/x.html.twig', 'emails/x.php', 'other/x.html.twig', 'emails/a b.html.twig'] as $template) {
            $this->refused(static fn () => $world->admin->create(['template' => $template] + CampaignWorld::valid()), 422);
        }
        $ok = $world->admin->create(['template' => 'emails/newsletter/special.html.twig'] + CampaignWorld::valid());
        self::assertSame('emails/newsletter/special.html.twig', $ok->getTemplate());
        self::assertSame('emails/newsletter/campaign.html.twig', $world->admin->create(['template' => ''] + CampaignWorld::valid())->getTemplate());
    }

    public function testACampaignIsEditedWhileItHasNotStartedAndNotAfter(): void
    {
        $world = $this->world();
        $campaign = $world->admin->create(CampaignWorld::valid());
        $id = (int) $campaign->getId();

        self::assertSame('Another', $world->admin->update($id, ['subject' => 'Another'] + CampaignWorld::valid())->getSubject());

        $world->confirmed('a@example.org');
        $world->admin->send($id, 1, null);
        $this->refused(static fn () => $world->admin->update($id, CampaignWorld::valid()), 409);
        $this->refused(static fn () => $world->admin->get(999), 404);
    }

    public function testThePreviewIsTheMailWithoutAPersonalLinkAndAFailureIsSaid(): void
    {
        $world = $this->world();
        $id = (int) $world->admin->create(CampaignWorld::valid())->getId();

        $preview = $world->admin->preview($id);

        self::assertSame('News of May', $preview['subject']);
        self::assertStringContainsString('<p>News of May</p>', $preview['html']);
        self::assertSame('news@example.org', $preview['from']);
        self::assertSame(0, $world->mailer->sent);

        $other = (int) $world->admin->create(['template' => 'emails/missing.html.twig'] + CampaignWorld::valid())->getId();
        $this->refused(static fn () => $world->admin->preview($other), 422);
    }

    public function testATestGoesToTheAddressesGivenAndABadAddressIsRefusedWithItsPath(): void
    {
        $world = $this->world();
        $id = (int) $world->admin->create(CampaignWorld::valid())->getId();

        self::assertSame(2, $world->admin->test($id, ['a@example.org', 'b@example.org']));
        $error = $this->refused(static fn () => $world->admin->test($id, ['nope']), 422);
        self::assertSame(['addresses'], array_column($error->problems, 'path'));
    }

    public function testASchedulingNeedsAFutureDateAndCanBeTakenBack(): void
    {
        $world = $this->world();
        $id = (int) $world->admin->create(CampaignWorld::valid())->getId();

        $this->refused(static fn () => $world->admin->schedule($id, 'not a date'), 422);
        $this->refused(static fn () => $world->admin->schedule($id, '2001-01-01T10:00:00+00:00'), 422);

        $campaign = $world->admin->schedule($id, '2099-01-01T10:00:00+00:00');
        self::assertSame(CampaignStatus::Scheduled, $campaign->getStatus());
        self::assertSame(CampaignStatus::Draft, $world->admin->unschedule($id)->getStatus());
        $this->refused(static fn () => $world->admin->unschedule($id), 409);
    }

    public function testSendingNeedsPeopleAndTheNumberThePersonSaw(): void
    {
        $world = $this->world();
        $id = (int) $world->admin->create(CampaignWorld::valid())->getId();
        $this->refused(static fn () => $world->admin->send($id, 0, null), 422);

        $world->confirmed('a@example.org');
        $world->confirmed('b@example.org');

        $stale = $this->refused(static fn () => $world->admin->send($id, 1, null), 409);
        self::assertStringContainsString('now has 2 people, you saw 1', $stale->getMessage());
        self::assertSame([], $world->bus->dispatched);

        $campaign = $world->admin->send($id, 2, null);
        self::assertSame(CampaignStatus::Sending, $campaign->getStatus());
        self::assertInstanceOf(SendCampaign::class, $world->bus->messages()[0]);
        $this->refused(static fn () => $world->admin->send($id, 2, null), 409);
    }

    public function testABigListNeedsTheNameOfTheCampaignTyped(): void
    {
        $world = $this->world(confirmAbove: 1);
        $id = (int) $world->admin->create(CampaignWorld::valid())->getId();
        $world->confirmed('a@example.org');
        $world->confirmed('b@example.org');
        self::assertTrue($world->admin->view($world->admin->get($id))['confirmName']);

        $error = $this->refused(static fn () => $world->admin->send($id, 2, null), 422);
        self::assertSame(['confirm'], array_column($error->problems, 'path'));
        $this->refused(static fn () => $world->admin->send($id, 2, 'may'), 422);
        self::assertSame(CampaignStatus::Sending, $world->admin->send($id, 2, ' May ')->getStatus());
    }

    public function testASmallListNeedsNoName(): void
    {
        $world = $this->world();
        $world->confirmed('a@example.org');

        self::assertFalse($world->admin->needsName(1000));
        self::assertTrue($world->admin->needsName(1001));
        self::assertFalse($world->admin->needsName(0));
        self::assertTrue($this->world(confirmAbove: 0)->admin->needsName(1));
    }

    public function testACampaignThatCannotBeMadeIsNotSent(): void
    {
        $world = $this->world();
        $id = (int) $world->admin->create(['template' => 'emails/missing.html.twig'] + CampaignWorld::valid())->getId();
        $world->confirmed('a@example.org');

        $this->refused(static fn () => $world->admin->send($id, 1, null), 422);
        self::assertSame(CampaignStatus::Draft, $world->admin->get($id)->getStatus());
        self::assertSame([], $world->bus->dispatched);
    }

    public function testCancelRetryAndTheReport(): void
    {
        $world = $this->world();
        $id = (int) $world->admin->create(CampaignWorld::valid())->getId();
        $world->confirmed('ok@example.org');
        $world->confirmed('bad@example.org');
        $world->mailer->refuses = ['bad@example.org'];
        $world->admin->send($id, 2, null);
        $world->sender->begin($id, false);
        $world->sender->processBatch($id);
        $world->sender->processBatch($id, 99);

        $report = $world->admin->report($id);
        self::assertSame([1, 1], [$report['counts']['sent'], $report['counts']['failed']]);
        self::assertSame('bad@example.org', $report['failed'][0]['email']);
        self::assertStringContainsString('Connection refused', (string) $report['failed'][0]['error']);

        $world->mailer->refuses = [];
        self::assertSame(1, $world->admin->retry($id));
        $this->refused(static fn () => $world->admin->cancel($id + 5), 404);
        self::assertSame(1, $world->admin->cancel($id), 'the one that waited again will not go out');
        $this->refused(static fn () => $world->admin->cancel($id), 409);
    }

    public function testOnlyACampaignThatHasNotGoneOutIsDeletedWithItsLines(): void
    {
        $world = $this->world();
        $draft = (int) $world->admin->create(CampaignWorld::valid())->getId();
        $world->admin->delete($draft);
        $this->refused(static fn () => $world->admin->get($draft), 404);

        $sent = (int) $world->admin->create(CampaignWorld::valid())->getId();
        $world->confirmed('a@example.org');
        $world->admin->send($sent, 1, null);
        $this->refused(static fn () => $world->admin->delete($sent), 409);
    }
}
