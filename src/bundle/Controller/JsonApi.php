<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaNewsletter\Controller;

use Masilia\IbexaNewsletter\Admin\AdminError;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * What the controllers of the JSON API of the admin have in common: a refusal of the services becomes an answer with its status and the
 * fields at fault, and the body of a request is read as an object.
 *
 * @internal
 */
trait JsonApi
{
    /**
     * @template T of Response
     *
     * @param callable(): T $action
     *
     * @return T|JsonResponse
     */
    private function guarded(callable $action): Response
    {
        try {
            return $action();
        } catch (AdminError $e) {
            return new JsonResponse(['error' => ['code' => $e->errorCode, 'message' => $e->getMessage()], 'problems' => $e->problems], $e->status);
        }
    }

    /** @return array<string, mixed> */
    private static function body(Request $request): array
    {
        $body = json_decode($request->getContent(), true);
        if (!is_array($body)) {
            throw AdminError::invalid('The body must be a JSON object.');
        }

        return $body;
    }

    /** @param array<string, mixed> $body */
    private static function text(array $body, string $key): string
    {
        return is_string($body[$key] ?? null) ? $body[$key] : '';
    }

    /** @param array<string, mixed> $body */
    private static function nullableText(array $body, string $key): ?string
    {
        return is_string($body[$key] ?? null) ? $body[$key] : null;
    }
}
