<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Tests\Admin;

use Masilia\IbexaNewsletter\Admin\AdminError;
use Masilia\IbexaNewsletter\Admin\SubscriberAdmin;
use Masilia\IbexaNewsletter\Persistence\DoctrineConsentStore;
use Masilia\IbexaNewsletter\Persistence\DoctrineListStore;
use Masilia\IbexaNewsletter\Persistence\DoctrineSubscriberDirectory;
use Masilia\IbexaNewsletter\Persistence\DoctrineSubscriberStore;
use Masilia\IbexaNewsletter\Persistence\Entity\Subscriber;
use Masilia\IbexaNewsletter\Subscription\SubscriberStatus;
use Masilia\IbexaNewsletter\Subscription\SubscriptionMailer;
use Masilia\IbexaNewsletter\Subscription\Subscriptions;
use Masilia\IbexaNewsletter\Tests\Support\CountingMailer;
use Masilia\IbexaNewsletter\Tests\Support\TestDatabase;
use Masilia\IbexaNewsletter\Tests\Support\TestSettings;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\RequestContext;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

final class SubscriberAdminTest extends TestCase
{
    private SubscriberAdmin $admin;

    private DoctrineSubscriberStore $store;

    private DoctrineConsentStore $consents;

    private CountingMailer $mailer;

    protected function setUp(): void
    {
        $em = TestDatabase::entityManager();
        $this->store = new DoctrineSubscriberStore($em);
        $this->consents = new DoctrineConsentStore($em);
        $lists = new DoctrineListStore($em);
        $lists->ensure('fr', 'FR');
        $lists->ensure('en', 'EN');
        $this->mailer = new CountingMailer();
        $mailer = $this->mailer;
        $urls = new class implements UrlGeneratorInterface {
            public function generate(string $name, array $parameters = [], int $referenceType = self::ABSOLUTE_PATH): string
            {
                return 'https://site.test/'.$name;
            }

            public function setContext(RequestContext $context): void
            {
            }

            public function getContext(): RequestContext
            {
                return new RequestContext();
            }
        };
        $settings = TestSettings::fromParameters(['masilia_ibexa_newsletter:from_address' => 'news@example.org']);
        $twig = new Environment(new ArrayLoader(['@ibexadesign/emails/subscription_confirmation.html.twig' => '{{ confirmUrl }}']));
        $subscriptions = new Subscriptions($this->store, new SubscriptionMailer($mailer, $twig, $settings), $urls, $settings, new NullLogger(), $this->consents, $lists);
        $this->admin = new SubscriberAdmin(new DoctrineSubscriberDirectory($em), $this->store, $lists, $this->consents, $subscriptions);
    }

    private function subscriber(string $email, string $list = 'fr', bool $confirmed = false): Subscriber
    {
        $subscriber = (new Subscriber())->setEmail($email)->setListId($list)->setConfirmed($confirmed);
        $this->store->add($subscriber);

        return $subscriber;
    }

    public function testASubscriberIsRenamedAndANameLeftEmptyIsNoName(): void
    {
        $id = (int) $this->subscriber('a@example.org')->getId();

        self::assertSame('Ada', $this->admin->rename($id, ' Ada ')->getName());
        self::assertNull($this->admin->rename($id, '  ')->getName());

        $this->expectException(AdminError::class);
        $this->admin->rename($id, str_repeat('x', 256));
    }

    public function testASubscriberIsMovedToAnotherListThatExistsAndWhereTheyAreNot(): void
    {
        $id = (int) $this->subscriber('a@example.org')->getId();
        $this->subscriber('a@example.org', 'en');
        $other = (int) $this->subscriber('b@example.org')->getId();

        $this->assertRefused(fn () => $this->admin->moveToList($id, 'en'), 409);
        $this->assertRefused(fn () => $this->admin->moveToList($id, 'nope'), 404);
        self::assertSame('en', $this->admin->moveToList($other, 'en')->getListId());
        self::assertSame('en', $this->admin->moveToList($other, 'en')->getListId(), 'moving to the same list is nothing');
    }

    public function testOnlyAPendingSubscriberIsAskedToConfirmAgainWithANewLink(): void
    {
        $pending = $this->subscriber('a@example.org');
        $pending->generateConfirmationToken();
        $old = $pending->getConfirmationToken();
        $confirmed = (int) $this->subscriber('b@example.org', 'fr', true)->getId();

        $this->admin->resendConfirmation((int) $pending->getId());

        self::assertSame(1, $this->mailer->sent);
        self::assertNotSame($old, $pending->getConfirmationToken());
        $this->assertRefused(fn () => $this->admin->resendConfirmation($confirmed), 409);
        self::assertSame(1, $this->mailer->sent);
    }

    public function testDeletingASubscriberDeletesTheProofsOfTheirConsentToo(): void
    {
        $subscriber = $this->subscriber('a@example.org');
        $id = (int) $subscriber->getId();
        $this->consents->record($subscriber, 'text', '1', null, 'form');
        $this->consents->record($subscriber, 'text', '2', null, 'form');
        $keeper = $this->subscriber('b@example.org');
        $this->consents->record($keeper, 'text', '1', null, 'form');

        $this->admin->delete($id);

        $this->assertRefused(fn () => $this->admin->get($id), 404);
        self::assertSame([], $this->consents->forSubscriber($id));
        self::assertCount(1, $this->consents->forSubscriber((int) $keeper->getId()));
        self::assertSame(SubscriberStatus::Pending, $this->admin->get((int) $keeper->getId())->getStatus());
    }

    private function assertRefused(callable $call, int $status): void
    {
        try {
            $call();
            self::fail('Refused.');
        } catch (AdminError $e) {
            self::assertSame($status, $e->status);
        }
    }
}
