<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Tests\Persistence;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Masilia\IbexaNewsletter\Campaign\CampaignStatus;
use Masilia\IbexaNewsletter\Persistence\DoctrineCampaignStore;
use Masilia\IbexaNewsletter\Persistence\DoctrineDeliveryStore;
use Masilia\IbexaNewsletter\Persistence\Entity\Campaign;
use Masilia\IbexaNewsletter\Persistence\Entity\Subscriber;
use Masilia\IbexaNewsletter\Tests\Support\TestDatabase;
use PHPUnit\Framework\TestCase;

/** The queries of the campaigns, run on a database. */
final class DeliveryStoreTest extends TestCase
{
    private EntityManagerInterface $em;

    private DoctrineDeliveryStore $deliveries;

    private DoctrineCampaignStore $campaigns;

    protected function setUp(): void
    {
        $this->em = TestDatabase::entityManager();
        $this->deliveries = new DoctrineDeliveryStore($this->em);
        $this->campaigns = new DoctrineCampaignStore($this->em);
    }

    private function subscriber(string $email, string $list, bool $confirmed, bool $left = false, bool $rejected = false): Subscriber
    {
        $subscriber = (new Subscriber())->setEmail($email)->setListId($list)->setConfirmed($confirmed);
        $left && $subscriber->unsubscribe();
        $rejected && $subscriber->reject();
        $this->em->persist($subscriber);
        $this->em->flush();

        return $subscriber;
    }

    private function people(): void
    {
        $this->subscriber('in1@example.org', 'fr', true);
        $this->subscriber('in2@example.org', 'fr', true);
        $this->subscriber('pending@example.org', 'fr', false);
        $this->subscriber('left@example.org', 'fr', true, left: true);
        $this->subscriber('bounced@example.org', 'fr', true, rejected: true);
        $this->subscriber('other@example.org', 'en', true);
    }

    public function testOnlyTheConfirmedPeopleOfTheListGetALine(): void
    {
        $this->people();

        self::assertSame(2, $this->deliveries->prepare(1, 'fr'));
        self::assertSame(['pending' => 2, 'sending' => 0, 'sent' => 0, 'failed' => 0, 'skipped' => 0], $this->deliveries->counts(1));
    }

    public function testPreparingAgainMakesNoSecondLineForTheSamePerson(): void
    {
        $this->people();
        $this->deliveries->prepare(1, 'fr');
        $this->subscriber('late@example.org', 'fr', true);

        self::assertSame(1, $this->deliveries->prepare(1, 'fr'), 'only the one that has no line yet');
        self::assertSame(0, $this->deliveries->prepare(1, 'fr'));
        self::assertSame(3, $this->deliveries->counts(1)['pending']);
        self::assertSame(3, $this->deliveries->prepare(2, 'fr'), 'another campaign has its own lines');
    }

    public function testTheLinesThatWaitComeByBatchesInOrder(): void
    {
        $this->people();
        $this->deliveries->prepare(1, 'fr');

        $first = $this->deliveries->pending(1, 1);
        self::assertCount(1, $first);
        $second = $this->deliveries->pending(1, 5, (int) $first[0]->getId());
        self::assertCount(1, $second);
        self::assertGreaterThan($first[0]->getId(), $second[0]->getId());
        self::assertSame([], $this->deliveries->pending(1, 5, (int) $second[0]->getId()));
    }

    public function testASentLineIsNoLongerPendingAndAFailedOneKeepsItsReason(): void
    {
        $this->people();
        $this->deliveries->prepare(1, 'fr');
        [$a, $b] = $this->deliveries->pending(1, 5);
        $a->markSent();
        $b->markFailed(str_repeat('x', 2000));
        $this->deliveries->save();

        self::assertSame(['pending' => 0, 'sending' => 0, 'sent' => 1, 'failed' => 1, 'skipped' => 0], $this->deliveries->counts(1));
        self::assertSame(1000, mb_strlen((string) $this->deliveries->failed(1)[0]->getError()));
        self::assertSame(1, $this->deliveries->failed(1)[0]->getAttempts());
    }

    public function testCancellingSkipsWhatWaitsAndKeepsWhatWasSent(): void
    {
        $this->people();
        $this->deliveries->prepare(1, 'fr');
        $this->deliveries->pending(1, 1)[0]->markSent();
        $this->deliveries->save();

        self::assertSame(1, $this->deliveries->skipPending(1, 'cancelled'));
        self::assertSame(['pending' => 0, 'sending' => 0, 'sent' => 1, 'failed' => 0, 'skipped' => 1], $this->deliveries->counts(1));
    }

    public function testThePersonsLinesGoWithThemAndOthersStay(): void
    {
        $this->people();
        $this->deliveries->prepare(1, 'fr');
        $this->deliveries->prepare(2, 'fr');
        $first = $this->deliveries->pending(1, 1)[0];
        $person = $first->getSubscriberId();

        self::assertSame(2, $this->deliveries->eraseForSubscriber($person));
        self::assertSame(1, $this->deliveries->counts(1)['pending']);
        self::assertSame(1, $this->deliveries->eraseForCampaign(1));
        self::assertSame(1, $this->deliveries->counts(2)['pending']);
    }

    public function testTheCampaignsAreListedByStatusAndTheDueOnesComeInOrder(): void
    {
        $draft = new Campaign('draft', 's', 'fr', 'site');
        $late = (new Campaign('late', 's', 'fr', 'site'))->schedule(new DateTimeImmutable('2030-01-01'));
        $due2 = (new Campaign('due2', 's', 'fr', 'site'))->schedule(new DateTimeImmutable('2020-02-01'));
        $due1 = (new Campaign('due1', 's', 'fr', 'site'))->schedule(new DateTimeImmutable('2020-01-01'));
        foreach ([$draft, $late, $due2, $due1] as $campaign) {
            $this->campaigns->add($campaign);
        }

        self::assertCount(4, $this->campaigns->all());
        self::assertCount(3, $this->campaigns->all(CampaignStatus::Scheduled));
        self::assertSame(['due1', 'due2'], array_map(static fn (Campaign $c): string => $c->getName(), $this->campaigns->due(new DateTimeImmutable('2025-01-01'))));
        self::assertSame('due1', $this->campaigns->find((int) $due1->getId())?->getName());
    }

    public function testOnlyTheFirstToAskGetsALineSoAMailIsNeverWrittenTwice(): void
    {
        $this->people();
        $this->deliveries->prepare(1, 'fr');
        [$line] = $this->deliveries->pending(1, 1);

        self::assertTrue($this->deliveries->claim($line));
        self::assertFalse($this->deliveries->claim($line), 'the same batch handled twice');
        self::assertSame(1, $this->deliveries->counts(1)['sending']);
        self::assertCount(1, $this->deliveries->pending(1, 5), 'a claimed line is no longer waiting');
    }

    public function testARetryTakesUpTheFailedWithTriesLeftAndTheOnesLeftSendingButNotTheSent(): void
    {
        $this->people();
        $this->deliveries->prepare(1, 'fr');
        [$a, $b] = $this->deliveries->pending(1, 5);
        $this->deliveries->claim($a);
        $b->markFailed('boom');
        $this->deliveries->save();
        $this->deliveries->prepare(2, 'fr');
        $sent = $this->deliveries->pending(2, 1)[0];
        $sent->markSent();
        $this->deliveries->save();

        self::assertSame(2, $this->deliveries->retry(1, 3));
        self::assertSame(['pending' => 2, 'sending' => 0, 'sent' => 0, 'failed' => 0, 'skipped' => 0], $this->deliveries->counts(1));
        self::assertSame(1, $this->deliveries->counts(2)['sent'], 'what was sent is not written again');
    }

    public function testALineThatHasUsedItsTriesStaysFailed(): void
    {
        $this->people();
        $this->deliveries->prepare(1, 'fr');
        $line = $this->deliveries->pending(1, 1)[0];
        $line->markFailed('1')->markFailed('2')->markFailed('3');
        $this->deliveries->save();

        self::assertSame(0, $this->deliveries->retry(1, 3));
        self::assertSame(1, $this->deliveries->counts(1)['failed']);
    }
}
