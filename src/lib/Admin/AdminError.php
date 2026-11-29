<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Admin;

use RuntimeException;

/**
 * What an operation of the admin refuses, with the HTTP status that says it and, for a change that is wrong, the fields at fault.
 *
 * @internal
 */
final class AdminError extends RuntimeException
{
    /**
     * @param list<array{path: string, message: string}> $problems
     */
    private function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly int $status,
        public readonly array $problems = [],
    ) {
        parent::__construct($message);
    }

    public static function notFound(string $message): self
    {
        return new self('not_found', $message, 404);
    }

    /** @param list<array{path: string, message: string}> $problems */
    public static function invalid(string $message, array $problems = []): self
    {
        return new self('invalid', $message, 422, $problems);
    }

    /** The user's role does not cover this site (or its list). */
    public static function forbidden(string $message): self
    {
        return new self('forbidden', $message, 403);
    }

    public static function conflict(string $message): self
    {
        return new self('conflict', $message, 409);
    }
}
