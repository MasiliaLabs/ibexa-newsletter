<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Tests\Support;

use Masilia\IbexaNewsletter\Persistence\ConsentStore;
use Masilia\IbexaNewsletter\Persistence\Entity\ConsentRecord;
use Masilia\IbexaNewsletter\Persistence\Entity\NewsletterList;
use Masilia\IbexaNewsletter\Persistence\Entity\Subscriber;
use Masilia\IbexaNewsletter\Persistence\ListStore;
use Masilia\IbexaNewsletter\Persistence\SubscriberStore;
use ReflectionProperty;

/** The three stores of the newsletter, in memory, for the tests of what uses them. */
final class InMemoryStores implements SubscriberStore, ConsentStore, ListStore
{
    /** @var array<string, Subscriber> */
    public array $subscribers = [];

    /** @var list<ConsentRecord> */
    public array $consents = [];

    /** @var array<string, NewsletterList> */
    public array $lists = [];

    private int $nextId = 1;

    public function byEmail(string $email, string $listId = 'default'): ?Subscriber
    {
        return $this->subscribers[$listId.'|'.$email] ?? null;
    }

    public function byToken(string $token, string $listId = 'default'): ?Subscriber
    {
        foreach ($this->subscribers as $subscriber) {
            if ($subscriber->getConfirmationToken() === $token && $subscriber->getListId() === $listId) {
                return $subscriber;
            }
        }

        return null;
    }

    public function count(?string $listId = null): int
    {
        return count($this->latest(PHP_INT_MAX, $listId));
    }

    public function latest(int $limit, ?string $listId = null): array
    {
        return array_slice(array_reverse(array_values(array_filter($this->subscribers, static fn (Subscriber $s): bool => $listId === null || $s->getListId() === $listId))), 0, $limit);
    }

    public function add(Subscriber|NewsletterList $item): void
    {
        if ($item instanceof NewsletterList) {
            $this->lists[$item->getIdentifier()] = $item;

            return;
        }
        (new ReflectionProperty(Subscriber::class, 'id'))->setValue($item, $this->nextId++);
        $this->subscribers[$item->getListId().'|'.$item->getEmail()] = $item;
    }

    public function save(): void
    {
    }

    public function record(Subscriber $subscriber, string $text, string $version, ?string $ip, string $source): void
    {
        $this->consents[] = new ConsentRecord((int) $subscriber->getId(), $subscriber->getListId(), $text, $version, $ip, $source);
    }

    public function forSubscriber(int $subscriberId): array
    {
        return array_values(array_filter($this->consents, static fn (ConsentRecord $c): bool => $c->getSubscriberId() === $subscriberId));
    }

    public function eraseFor(int $subscriberId): int
    {
        $before = count($this->consents);
        $this->consents = array_values(array_filter($this->consents, static fn (ConsentRecord $c): bool => $c->getSubscriberId() !== $subscriberId));

        return $before - count($this->consents);
    }

    public function all(): array
    {
        return array_values($this->lists);
    }

    public function byIdentifier(string $identifier): ?NewsletterList
    {
        return $this->lists[$identifier] ?? null;
    }

    public function ensure(string $identifier, string $name): NewsletterList
    {
        return $this->lists[$identifier] ??= new NewsletterList($identifier, $name);
    }

    public function remove(NewsletterList $list): void
    {
        unset($this->lists[$list->getIdentifier()]);
    }
}
