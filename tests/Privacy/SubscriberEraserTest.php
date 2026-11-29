<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Tests\Privacy;

use Masilia\IbexaNewsletter\Persistence\DoctrineConsentStore;
use Masilia\IbexaNewsletter\Persistence\DoctrineErasureStore;
use Masilia\IbexaNewsletter\Persistence\DoctrineSubscriberDirectory;
use Masilia\IbexaNewsletter\Persistence\Entity\ErasureRecord;
use Masilia\IbexaNewsletter\Persistence\Entity\Subscriber;
use Masilia\IbexaNewsletter\Privacy\SubscriberDataExport;
use Masilia\IbexaNewsletter\Privacy\SubscriberEraser;
use Masilia\IbexaNewsletter\Tests\Support\TestDatabase;
use PHPUnit\Framework\TestCase;

final class SubscriberEraserTest extends TestCase
{
    public function testAnErasureRemovesThePersonAndTheirProofsAndLeavesATraceThatHoldsNothingAboutThem(): void
    {
        $em = TestDatabase::entityManager();
        $directory = new DoctrineSubscriberDirectory($em);
        $consents = new DoctrineConsentStore($em);
        $erasures = new DoctrineErasureStore($em);
        $ada = (new Subscriber())->setEmail('ada@example.org')->setName('Ada Lovelace')->setListId('fr')->setConfirmed(true);
        $bob = (new Subscriber())->setEmail('bob@example.org')->setListId('fr')->setConfirmed(true);
        $em->persist($ada);
        $em->persist($bob);
        $em->flush();
        $consents->record($ada, 'text', '1', '203.0.113.0', 'form');
        $consents->record($bob, 'text', '1', null, 'form');

        $deliveries = new \Masilia\IbexaNewsletter\Persistence\DoctrineDeliveryStore($em);
        $deliveries->prepare(1, 'fr');
        self::assertSame(2, $deliveries->counts(1)['pending']);

        (new SubscriberEraser($directory, $consents, $erasures, $deliveries))->erase($ada, SubscriberEraser::SOURCE_CLI);

        self::assertSame(1, $deliveries->counts(1)['pending'], 'the lines of the person go with them');

        self::assertSame([], $directory->byEmail('ada@example.org'));
        self::assertNotSame([], $directory->byEmail('bob@example.org'));
        self::assertSame(1, (int) $em->getConnection()->fetchOne('SELECT COUNT(*) FROM masilia_newsletter_consent'));

        $traces = $erasures->latest(10);
        self::assertCount(1, $traces);
        self::assertSame(['fr', 'cli'], [$traces[0]->getListId(), $traces[0]->getSource()]);

        // Nothing in the trace can lead back to the person: the columns are the list, the way and the date.
        $row = $em->getConnection()->fetchAssociative('SELECT * FROM masilia_newsletter_erasure');
        self::assertIsArray($row);
        self::assertSame(['erased_at', 'id', 'list_id', 'source'], (static function (array $keys): array {
            sort($keys);

            return $keys;
        })(array_keys($row)));
        self::assertStringNotContainsString('ada', strtolower(implode(' ', array_map(strval(...), $row))));
        self::assertInstanceOf(ErasureRecord::class, $traces[0]);
    }

    public function testTheDataOfAPersonHasEverythingKeptAndNoSecret(): void
    {
        $em = TestDatabase::entityManager();
        $consents = new DoctrineConsentStore($em);
        $ada = (new Subscriber())->setEmail('ada@example.org')->setName('Ada')->setListId('fr')->setConfirmed(true);
        $ada->generateConfirmationToken();
        $em->persist($ada);
        $em->flush();
        $consents->record($ada, 'I agree', '3', '203.0.113.0', 'form');

        $data = (new SubscriberDataExport($consents))->for($ada);

        self::assertSame('ada@example.org', $data['subscriber']['email']);
        self::assertSame('confirmed', $data['subscriber']['status']);
        self::assertSame([['given_at' => $data['consents'][0]['given_at'], 'list' => 'fr', 'ip' => '203.0.113.0', 'text' => 'I agree', 'version' => '3', 'source' => 'form']], $data['consents']);
        self::assertStringNotContainsString((string) $ada->getConfirmationToken(), (string) json_encode($data));
    }
}
