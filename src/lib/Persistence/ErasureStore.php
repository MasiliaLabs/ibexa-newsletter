<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Persistence;

use Masilia\IbexaNewsletter\Persistence\Entity\ErasureRecord;

/**
 * Where the traces of erasures are kept.
 *
 * @internal
 */
interface ErasureStore
{
    /** Somebody was erased from a list, now. Nothing about them is given: it is the point. */
    public function record(string $listId, string $source): void;

    /** @return list<ErasureRecord> The latest first */
    public function latest(int $limit): array;
}
