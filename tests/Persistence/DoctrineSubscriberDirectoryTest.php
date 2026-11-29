<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Tests\Persistence;

use Doctrine\ORM\EntityManagerInterface;
use Masilia\IbexaNewsletter\Persistence\DoctrineSubscriberDirectory;
use Masilia\IbexaNewsletter\Persistence\Entity\Subscriber;
use Masilia\IbexaNewsletter\Subscription\SubscriberFilter;
use Masilia\IbexaNewsletter\Subscription\SubscriberStatus;
use Masilia\IbexaNewsletter\Tests\Support\TestDatabase;
use PHPUnit\Framework\TestCase;

/** The queries of the admin, run on a database: the status of a query is the status of getStatus(). */
final class DoctrineSubscriberDirectoryTest extends TestCase
{
    private EntityManagerInterface $em;

    private DoctrineSubscriberDirectory $directory;

    protected function setUp(): void
    {
        $this->em = TestDatabase::entityManager();
        $this->directory = new DoctrineSubscriberDirectory($this->em);

        $this->add('ada@example.org', 'Ada Lovelace', 'fr', confirmed: true);
        $this->add('bob@example.org', 'Bob', 'fr', confirmed: false);
        $this->add('carol@example.org', null, 'fr', confirmed: true, left: true);
        $this->add('dan@example.org', 'Dan', 'fr', confirmed: true, rejected: true);
        $this->add('eve@example.org', 'Eve', 'en', confirmed: true);
        $this->add('fay@example.org', '100% fan_club', 'en', confirmed: true);
        $this->em->flush();
        $this->em->clear();
    }

    private function add(string $email, ?string $name, string $list, bool $confirmed, bool $left = false, bool $rejected = false): void
    {
        $subscriber = (new Subscriber())->setEmail($email)->setName($name)->setListId($list)->setConfirmed($confirmed);
        $left && $subscriber->unsubscribe();
        $rejected && $subscriber->reject();
        $this->em->persist($subscriber);
    }

    /** @return list<string> */
    private function emails(SubscriberFilter $filter): array
    {
        $emails = array_map(static fn (Subscriber $s): string => $s->getEmail(), $this->directory->search($filter, 1, 50)->items);
        sort($emails);

        return $emails;
    }

    public function testEveryStatusOfAQueryIsTheStatusOfTheSubscriber(): void
    {
        self::assertSame(['bob@example.org'], $this->emails(new SubscriberFilter(status: SubscriberStatus::Pending)));
        self::assertSame(['ada@example.org', 'eve@example.org', 'fay@example.org'], $this->emails(new SubscriberFilter(status: SubscriberStatus::Confirmed)));
        self::assertSame(['carol@example.org'], $this->emails(new SubscriberFilter(status: SubscriberStatus::Unsubscribed)));
        self::assertSame(['dan@example.org'], $this->emails(new SubscriberFilter(status: SubscriberStatus::Rejected)));

        foreach ($this->directory->search(new SubscriberFilter(), 1, 50)->items as $subscriber) {
            $in = $this->directory->search(new SubscriberFilter(status: $subscriber->getStatus()), 1, 50)->items;
            self::assertContains($subscriber->getEmail(), array_map(static fn (Subscriber $s): string => $s->getEmail(), $in));
        }
    }

    public function testAListAndATextNarrowTheSearch(): void
    {
        self::assertSame(['eve@example.org', 'fay@example.org'], $this->emails(new SubscriberFilter(list: 'en')));
        self::assertSame(['ada@example.org'], $this->emails(new SubscriberFilter(query: 'LOVELACE')), 'the name, whatever the case');
        self::assertSame(['bob@example.org'], $this->emails(new SubscriberFilter(list: 'fr', query: 'bob@')));
        self::assertSame(['fay@example.org'], $this->emails(new SubscriberFilter(query: '% fan_')), 'a % and a _ are characters, not wildcards');
        self::assertSame([], $this->emails(new SubscriberFilter(query: '%@')), 'and a % alone matches nothing that has none');
    }

    public function testThePagesCountEveryoneAndTheLatestComesFirst(): void
    {
        $first = $this->directory->search(new SubscriberFilter(), 1, 2);
        $third = $this->directory->search(new SubscriberFilter(), 3, 2);

        self::assertSame(6, $first->total);
        self::assertSame(3, $first->pages());
        self::assertCount(2, $first->items);
        self::assertCount(2, $third->items);
        self::assertSame('fay@example.org', $first->items[0]->getEmail());
    }

    public function testTheCountsAreByListAndByStatus(): void
    {
        self::assertSame([
            'en' => ['total' => 2, 'pending' => 0, 'confirmed' => 2, 'unsubscribed' => 0, 'rejected' => 0],
            'fr' => ['total' => 4, 'pending' => 1, 'confirmed' => 1, 'unsubscribed' => 1, 'rejected' => 1],
        ], $this->directory->counts());
    }

    public function testEveryoneIsReadForAnExportByBatchesInOrder(): void
    {
        $emails = [];
        foreach ($this->directory->each(new SubscriberFilter(list: 'fr')) as $subscriber) {
            $emails[] = $subscriber->getEmail();
        }

        self::assertSame(['ada@example.org', 'bob@example.org', 'carol@example.org', 'dan@example.org'], $emails);
    }

    public function testASubscriberIsFoundByItsNumberAndRemoved(): void
    {
        $ada = $this->directory->search(new SubscriberFilter(query: 'ada@'), 1, 5)->items[0];
        $id = (int) $ada->getId();

        self::assertSame('ada@example.org', $this->directory->find($id)?->getEmail());
        $this->directory->remove($ada);
        self::assertNull($this->directory->find($id));
    }
}
