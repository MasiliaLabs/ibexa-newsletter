<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Tests\Support;

use RuntimeException;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\RawMessage;

/** A mailer that sends nothing, keeps what it was given, and can refuse some addresses. */
final class CountingMailer implements MailerInterface
{
    public int $sent = 0;

    /** @var list<RawMessage> */
    public array $messages = [];

    /** @var list<string> The addresses that the mailer refuses to write to */
    public array $refuses = [];

    public function send(RawMessage $message, ?Envelope $envelope = null): void
    {
        foreach ($message instanceof \Symfony\Component\Mime\Email ? $message->getTo() : [] as $to) {
            if (in_array($to->getAddress(), $this->refuses, true)) {
                throw new RuntimeException('Connection refused for '.$to->getAddress());
            }
        }
        ++$this->sent;
        $this->messages[] = $message;
    }
}
