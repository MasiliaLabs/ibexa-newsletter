<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Admin;

/**
 * What an import found in a file, and, when it was run for real, what it did.
 *
 * @internal
 */
final readonly class ImportReport
{
    /**
     * @param int                                                  $rows       The lines of data of the file
     * @param int                                                  $valid      The addresses that can be subscribed (once each)
     * @param int                                                  $existing   Of them, the ones the list has already (left as they are)
     * @param int                                                  $duplicates The lines that give an address that an earlier line gave
     * @param list<array{row: int, email: string, reason: string}> $invalid    The lines that cannot be used, with their line number in the file
     * @param int                                                  $created    The subscribers made (0 for a preview)
     */
    public function __construct(
        public int $rows,
        public int $valid,
        public int $existing,
        public int $duplicates,
        public array $invalid,
        public int $created = 0,
        public bool $written = false,
    ) {
    }

    /** @return array{rows: int, valid: int, new: int, existing: int, duplicates: int, invalid: list<array{row: int, email: string, reason: string}>, created: int, written: bool} */
    public function toArray(): array
    {
        return [
            'rows' => $this->rows,
            'valid' => $this->valid,
            'new' => $this->valid - $this->existing,
            'existing' => $this->existing,
            'duplicates' => $this->duplicates,
            'invalid' => $this->invalid,
            'created' => $this->created,
            'written' => $this->written,
        ];
    }
}
