<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Tests\Privacy;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use InvalidArgumentException;
use Masilia\IbexaNewsletter\Persistence\DoctrineConsentStore;
use Masilia\IbexaNewsletter\Persistence\DoctrineErasureStore;
use Masilia\IbexaNewsletter\Persistence\DoctrineSubscriberDirectory;
use Masilia\IbexaNewsletter\Persistence\Entity\Subscriber;
use Masilia\IbexaNewsletter\Privacy\PendingPurge;
use Masilia\IbexaNewsletter\Privacy\SubscriberEraser;
use Masilia\IbexaNewsletter\Tests\Support\TestDatabase;
use PHPUnit\Framework\TestCase;

final class PendingPurgeTest extends TestCase
{
    private EntityManagerInterface $em;

    private DoctrineSubscriberDirectory $directory;

    private DoctrineConsentStore $consents;

    private DoctrineErasureStore $erasures;

    private PendingPurge $purge;

    protected function setUp(): void
    {
        $this->em = TestDatabase::entityManager();
        $this->directory = new DoctrineSubscriberDirectory($this->em);
        $this->consents = new DoctrineConsentStore($this->em);
        $this->erasures = new DoctrineErasureStore($this->em);
        $this->purge = new PendingPurge($this->directory, new SubscriberEraser($this->directory, $this->consents, $this->erasures));

        $this->add('old-pending@example.org', 'fr', 40, confirmed: false);
        $this->add('old-pending-en@example.org', 'en', 40, confirmed: false);
        $this->add('new-pending@example.org', 'fr', 5, confirmed: false);
        $this->add('old-confirmed@example.org', 'fr', 400, confirmed: true);
        $this->add('old-left@example.org', 'fr', 400, confirmed: true, left: true);
    }

    private function add(string $email, string $list, int $daysAgo, bool $confirmed, bool $left = false): void
    {
        $subscriber = (new Subscriber())->setEmail($email)->setListId($list)->setConfirmed($confirmed);
        $left && $subscriber->unsubscribe();
        $this->em->persist($subscriber);
        $this->em->flush();
        $this->consents->record($subscriber, 'text', '1', null, 'form');
        // The column is named by the naming strategy of the project; this database has the default one.
        $column = $this->em->getClassMetadata(Subscriber::class)->getColumnName('createdAt');
        $this->em->getConnection()->executeStatement(sprintf('UPDATE masilia_newsletter_subscriber SET %s = ? WHERE id = ?', $column), [(new DateTimeImmutable("-{$daysAgo} days"))->format('Y-m-d H:i:s'), $subscriber->getId()]);
        $this->em->clear();
    }

    /** @return list<string> */
    private function remaining(): array
    {
        $emails = array_map(static fn (Subscriber $s): string => $s->getEmail(), $this->directory->search(new \Masilia\IbexaNewsletter\Subscription\SubscriberFilter(), 1, 50)->items);
        sort($emails);

        return $emails;
    }

    public function testOnlyThePendingOnesOlderThanTheLimitAreErasedWithTheirProofs(): void
    {
        $erased = $this->purge->purge(30, null, false);

        self::assertSame(2, $erased);
        self::assertSame(['new-pending@example.org', 'old-confirmed@example.org', 'old-left@example.org'], $this->remaining());
        $traces = $this->erasures->latest(10);
        self::assertCount(2, $traces);
        self::assertSame(['purge', 'purge'], [$traces[0]->getSource(), $traces[1]->getSource()]);
        self::assertSame(3, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM masilia_newsletter_consent'), 'the proofs of the erased are gone, the others stay');
    }

    public function testADryRunCountsAndErasesNothing(): void
    {
        self::assertSame(2, $this->purge->purge(30, null, true));
        self::assertCount(5, $this->remaining());
        self::assertSame([], $this->erasures->latest(10));
    }

    public function testAListCanBeTargeted(): void
    {
        self::assertSame(1, $this->purge->purge(30, 'en', false));
        self::assertContains('old-pending@example.org', $this->remaining());
        self::assertNotContains('old-pending-en@example.org', $this->remaining());
    }

    public function testALongerLimitSparesMore(): void
    {
        self::assertSame(0, $this->purge->purge(60, null, false));
        self::assertCount(5, $this->remaining());
    }

    public function testALimitUnderOneDayIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->purge->purge(0, null, false);
    }
}
