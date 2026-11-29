<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Admin;

use Masilia\IbexaNewsletter\Persistence\ConsentStore;
use Masilia\IbexaNewsletter\Persistence\Entity\NewsletterList;
use Masilia\IbexaNewsletter\Persistence\Entity\Subscriber;
use Masilia\IbexaNewsletter\Persistence\ListStore;
use Masilia\IbexaNewsletter\Persistence\SubscriberStore;
use RuntimeException;

/**
 * Subscribers from a CSV: a column `email` (and, if there is one, `name`) under a header. It is read first and written on a second
 * call, so that an administrator sees what the file holds before anything is kept. The people it makes are `confirmed` only when the
 * administrator says that they have the consent of all of them (it is then written in the proof of each); otherwise they are
 * `pending`, with no mail sent: a confirmation is asked for one at a time, from the admin.
 *
 * @internal
 */
final readonly class CsvImporter
{
    public const int MAX_ROWS = 5000;
    public const int MAX_BYTES = 2_000_000;

    public function __construct(
        private SubscriberStore $store,
        private ConsentStore $consents,
        private ListStore $lists,
    ) {
    }

    /** What the file holds for a list: nothing is kept. */
    public function preview(string $csv, string $list): ImportReport
    {
        return $this->run($csv, $list, false, false);
    }

    /**
     * @param bool $attested The administrator says that every person of the file consented: they are made `confirmed`
     */
    public function import(string $csv, string $list, bool $attested): ImportReport
    {
        return $this->run($csv, $list, true, $attested);
    }

    private function run(string $csv, string $list, bool $write, bool $attested): ImportReport
    {
        if (strlen($csv) > self::MAX_BYTES) {
            throw AdminError::invalid(sprintf('The file is too big: %d bytes at most.', self::MAX_BYTES));
        }
        if (!$this->lists->byIdentifier($list) instanceof NewsletterList) {
            throw AdminError::notFound(sprintf('There is no list "%s".', $list));
        }

        $lines = self::parse($csv);
        if ($lines === []) {
            throw AdminError::invalid('The file has no line.');
        }
        $header = array_map(static fn (string $cell): string => strtolower(trim($cell, " \t\n\r\0\x0B\xEF\xBB\xBF")), array_shift($lines));
        $emailColumn = array_search('email', $header, true);
        if ($emailColumn === false) {
            throw AdminError::invalid('The first line must name a column "email".');
        }
        $nameColumn = array_search('name', $header, true);
        if (count($lines) > self::MAX_ROWS) {
            throw AdminError::invalid(sprintf('%d lines at most in a file.', self::MAX_ROWS));
        }

        $seen = [];
        $invalid = [];
        $duplicates = 0;
        $valid = [];
        foreach ($lines as $index => $cells) {
            $row = $index + 2; // the header is the line 1
            $email = strtolower(trim($cells[$emailColumn] ?? ''));
            if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false || mb_strlen($email) > 255) {
                $invalid[] = ['row' => $row, 'email' => mb_substr($email, 0, 80), 'reason' => $email === '' ? 'no address' : 'not an email address'];
                continue;
            }
            if (isset($seen[$email])) {
                ++$duplicates;
                continue;
            }
            $seen[$email] = true;
            $name = $nameColumn === false ? '' : trim($cells[$nameColumn] ?? '');
            $valid[$email] = $name === '' ? null : mb_substr($name, 0, 255);
        }

        $existing = 0;
        $new = [];
        foreach ($valid as $email => $name) {
            if ($this->store->byEmail($email, $list) !== null) {
                ++$existing;
                continue;
            }
            $new[$email] = $name;
        }

        $created = 0;
        if ($write) {
            $text = $attested ? 'Imported by an administrator who attests the consent of the person.' : 'Imported by an administrator: the person has still to confirm.';
            foreach ($new as $email => $name) {
                $subscriber = (new Subscriber())->setEmail($email)->setName($name)->setListId($list)->setSource('import')->setConfirmed($attested);
                if (!$attested) {
                    $subscriber->generateConfirmationToken();
                }
                $this->store->add($subscriber);
                $this->consents->record($subscriber, $text, 'import', null, 'import');
                ++$created;
            }
        }

        return new ImportReport(count($lines), count($valid), $existing, $duplicates, $invalid, $created, $write);
    }

    /**
     * The cells of every line (the separator is the one that the header uses: a comma, a semicolon or a tab).
     *
     * @return list<list<string>>
     */
    private static function parse(string $csv): array
    {
        $csv = str_replace(["\r\n", "\r"], "\n", $csv);
        $first = strtok($csv, "\n");
        if ($first === false) {
            return [];
        }
        $separator = ',';
        $best = substr_count($first, ',');
        foreach ([';', "\t"] as $candidate) {
            if (substr_count($first, $candidate) > $best) {
                $separator = $candidate;
                $best = substr_count($first, $candidate);
            }
        }

        $handle = fopen('php://temp', 'r+');
        if ($handle === false) {
            throw new RuntimeException('A CSV needs a temporary stream.');
        }
        fwrite($handle, $csv);
        rewind($handle);
        $lines = [];
        while (($cells = fgetcsv($handle, null, $separator, '"', '')) !== false) {
            if ($cells === [null]) {
                continue; // an empty line
            }
            $lines[] = array_map(static fn (?string $cell): string => (string) $cell, $cells);
        }
        fclose($handle);

        return $lines;
    }
}
