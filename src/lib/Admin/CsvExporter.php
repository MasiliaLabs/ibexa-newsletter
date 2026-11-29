<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Admin;

use Generator;
use Masilia\IbexaNewsletter\Persistence\Entity\Subscriber;
use RuntimeException;

/**
 * The subscribers as a CSV, a line at a time (the whole file is never in memory). A cell that a spreadsheet would run as a formula
 * (it starts with `=`, `+`, `-`, `@`, a tab or a return) is written as text: a name given in a public form must not be able to do
 * anything when an administrator opens the export.
 *
 * @internal
 */
final class CsvExporter
{
    public const array HEADER = ['email', 'name', 'list', 'status', 'subscribed_at', 'source'];

    /**
     * @param iterable<Subscriber> $subscribers
     *
     * @return Generator<int, string> The lines, with their line end
     */
    public function lines(iterable $subscribers): Generator
    {
        yield self::line(self::HEADER);
        foreach ($subscribers as $subscriber) {
            yield self::line([
                $subscriber->getEmail(),
                $subscriber->getName() ?? '',
                $subscriber->getListId(),
                $subscriber->getStatus()->value,
                $subscriber->getCreatedAt()->format(DATE_ATOM),
                $subscriber->getSource(),
            ]);
        }
    }

    public static function safe(string $cell): string
    {
        return $cell !== '' && in_array($cell[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$cell : $cell;
    }

    /** @param list<string|int|float> $cells */
    public static function line(array $cells): string
    {
        $handle = fopen('php://temp', 'r+');
        if ($handle === false) {
            throw new RuntimeException('A CSV line needs a temporary stream.');
        }
        fputcsv($handle, array_map(static fn (string|int|float $cell): string => self::safe((string) $cell), $cells), ',', '"', '');
        rewind($handle);
        $line = (string) stream_get_contents($handle);
        fclose($handle);

        return $line;
    }
}
