<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Tests\Support;

use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;

/** A bus that keeps what was dispatched, with its stamps, and handles nothing: the test decides what runs. */
final class RecordingBus implements MessageBusInterface
{
    /** @var list<Envelope> */
    public array $dispatched = [];

    public function dispatch(object $message, array $stamps = []): Envelope
    {
        $envelope = Envelope::wrap($message, $stamps);
        $this->dispatched[] = $envelope;

        return $envelope;
    }

    /** @return list<object> The messages, without their stamps */
    public function messages(): array
    {
        return array_map(static fn (Envelope $e): object => $e->getMessage(), $this->dispatched);
    }
}
