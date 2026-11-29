<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Admin;

use Masilia\IbexaNewsletter\Persistence\Entity\Subscriber;
use Masilia\IbexaNewsletter\Persistence\ListStore;
use Masilia\IbexaNewsletter\Persistence\SubscriberDirectory;
use Masilia\IbexaNewsletter\Persistence\SubscriberStore;
use Masilia\IbexaNewsletter\Privacy\SubscriberDataExport;
use Masilia\IbexaNewsletter\Privacy\SubscriberEraser;
use Masilia\IbexaNewsletter\Security\NewsletterAccess;
use Masilia\IbexaNewsletter\Subscription\SubscriberFilter;
use Masilia\IbexaNewsletter\Subscription\SubscriberPage;
use Masilia\IbexaNewsletter\Subscription\SubscriberStatus;
use Masilia\IbexaNewsletter\Subscription\Subscriptions;

/**
 * The subscribers, as the admin changes them: seen, renamed, moved to another list, asked to confirm again, erased, and given their data.
 *
 * @internal
 */
final readonly class SubscriberAdmin
{
    public function __construct(
        private SubscriberDirectory $directory,
        private SubscriberStore $store,
        private ListStore $lists,
        private Subscriptions $subscriptions,
        private SubscriberEraser $eraser,
        private SubscriberDataExport $dataExport,
        private NewsletterAccess $access,
    ) {
    }

    public function search(SubscriberFilter $filter, int $page, int $limit): SubscriberPage
    {
        return $this->directory->search($this->scoped($filter, 'view_subscribers'), $page, $limit);
    }

    /**
     * The subscribers under a filter, for a file: the lists the role may take out only.
     *
     * @return iterable<Subscriber>
     */
    public function export(SubscriberFilter $filter): iterable
    {
        return $this->directory->each($this->scoped($filter, 'export_subscribers'));
    }

    /** @param string $function What the person means to do with the subscriber: the list of the subscriber must be one the role covers for it */
    public function get(int $id, string $function = 'view_subscribers'): Subscriber
    {
        $subscriber = $this->directory->find($id) ?? throw AdminError::notFound(sprintf('There is no subscriber %d.', $id));
        $this->guard($subscriber->getListId(), $function);

        return $subscriber;
    }

    /** Whether the role covers the list for the function; refused with a 403 if not. */
    public function guard(string $list, string $function): void
    {
        if (!$this->access->canList($list, $function)) {
            throw AdminError::forbidden(sprintf('Your role does not cover the list "%s" for this.', $list));
        }
    }

    /** The filter, narrowed to the lists the role covers; a list that is asked for and not covered is refused. */
    private function scoped(SubscriberFilter $filter, string $function): SubscriberFilter
    {
        $allowed = $this->access->allowedLists($function);
        // What the filter asks for (the lists of a site), within what the role covers: a filter narrows, it never widens.
        $lists = $allowed === null ? $filter->lists : ($filter->lists === null ? $allowed : array_values(array_intersect($filter->lists, $allowed)));
        if ($filter->list !== null && $filter->list !== '') {
            $this->guard($filter->list, $function);
        }

        return new SubscriberFilter($filter->list, $filter->status, $filter->query, $filter->createdBefore, $lists);
    }

    public function rename(int $id, ?string $name): Subscriber
    {
        $subscriber = $this->get($id, 'manage_subscribers');
        $name = $name === null ? null : trim($name);
        if ($name !== null && mb_strlen($name) > 255) {
            throw AdminError::invalid('The subscriber is not valid.', [['path' => 'name', 'message' => 'A name of 255 characters at most.']]);
        }
        $subscriber->setName($name === '' ? null : $name);
        $this->store->save();

        return $subscriber;
    }

    public function moveToList(int $id, string $list): Subscriber
    {
        $subscriber = $this->get($id, 'manage_subscribers');
        if ($this->lists->byIdentifier($list) === null) {
            throw AdminError::notFound(sprintf('There is no list "%s".', $list));
        }
        $this->guard($list, 'manage_subscribers');
        if ($subscriber->getListId() === $list) {
            return $subscriber;
        }
        if ($this->store->byEmail($subscriber->getEmail(), $list) !== null) {
            throw AdminError::conflict(sprintf('%s is in the list "%s" already.', $subscriber->getEmail(), $list));
        }
        $subscriber->setListId($list);
        $this->store->save();

        return $subscriber;
    }

    /** Only a person that has not confirmed is asked again: whoever left or was refused is not written to. */
    public function resendConfirmation(int $id): Subscriber
    {
        $subscriber = $this->get($id, 'manage_subscribers');
        if ($subscriber->getStatus() !== SubscriberStatus::Pending) {
            throw AdminError::conflict(sprintf('A confirmation is asked of a pending subscriber only (this one is %s).', $subscriber->getStatus()->value));
        }
        $this->subscriptions->resendConfirmation($subscriber);

        return $subscriber;
    }

    /** The subscriber and the proofs of their consent go, and a trace that holds nothing about them says that it was done (GDPR). */
    public function delete(int $id): void
    {
        $this->eraser->erase($this->get($id, 'manage_subscribers'), SubscriberEraser::SOURCE_ADMIN);
    }

    /**
     * Everything that is kept about the subscriber, to give to them (GDPR, right of access).
     *
     * @return array{generated_at: string, subscriber: array<string, mixed>, consents: list<array<string, mixed>>}
     */
    public function data(int $id): array
    {
        return $this->dataExport->for($this->get($id, 'export_subscribers'));
    }
}
