<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Tests\Support;

use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\RawMessage;

/** A mailer that sends nothing and counts what it was given. */
final class CountingMailer implements MailerInterface
{
    public int $sent = 0;

    public function send(RawMessage $message, ?Envelope $envelope = null): void
    {
        ++$this->sent;
    }
}
