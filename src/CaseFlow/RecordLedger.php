<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\CaseFlow;

use Maatify\PerCsKit\Report\Diagnostic;
use Maatify\PerCsKit\Report\Outcome;

/**
 * The set of review records for one verification run, with use tracking.
 *
 * The records file has one record per line, tab separated: four fields for a claim record (file, line of the owning
 * label, label text, exact comment text) and five for a context record (the same plus one neighbor comment text).
 * Empty lines are ignored. There is no fuzzy matching: a record applies only when every field equals the occurrence.
 * A malformed or duplicate record is an Error. A record that no occurrence consumed is stale: it authorizes
 * nothing and is reported as Unresolved so that it cannot linger unnoticed. A record that more than one distinct
 * occurrence matched is ambiguous and is reported as Unresolved too, never read as authorizing them all.
 */
final class RecordLedger
{
    /** @var array<string, array<string, true>> Record key to the distinct occurrences that matched it. */
    private array $bound = [];

    /**
     * @param list<ClaimRecord> $records Valid, distinct records.
     */
    private function __construct(private readonly array $records)
    {
        foreach ($records as $record) {
            $this->bound[$record->key()] = [];
        }
    }

    /**
     * Returns a ledger with no record.
     */
    public static function none(): self
    {
        return new self([]);
    }

    /**
     * Parses a records file.
     *
     * @return array{self, list<Diagnostic>} The ledger of the valid records and one Error per malformed or duplicate record.
     */
    public static function parse(string $contents): array
    {
        $records = [];
        $diagnostics = [];
        $seen = [];
        foreach (explode("\n", $contents) as $offset => $text) {
            $number = $offset + 1;
            $text = rtrim($text, "\r");
            if ($text === '') {
                continue;
            }
            $fields = explode("\t", $text);
            $problem = self::problem($fields);
            if ($problem !== null) {
                $diagnostics[] = new Diagnostic(Outcome::Error, 'RECORD_MALFORMED', '', $number, 'Review record line ' . $number . ' is malformed: ' . $problem . '.');
                continue;
            }
            $record = new ClaimRecord($fields[0], (int) $fields[1], $fields[2], $fields[3], $fields[4] ?? null, $number);
            if (isset($seen[$record->key()])) {
                $diagnostics[] = new Diagnostic(Outcome::Error, 'RECORD_DUPLICATE', '', $number, 'Review record line ' . $number . ' duplicates line ' . $seen[$record->key()] . '.');
                continue;
            }
            $seen[$record->key()] = $number;
            $records[] = $record;
        }

        return [new self($records), $diagnostics];
    }

    /**
     * Tells whether a claim record matches an occurrence exactly, and binds the record to that occurrence.
     *
     * @param int $position Byte offset of the claim comment in its source: the identity of the occurrence. Asking again
     *                      about the same occurrence is not a second occurrence.
     */
    public function hasClaim(string $file, int $line, string $label, string $comment, int $position): bool
    {
        return $this->consume(new ClaimRecord($file, $line, $label, $comment, null, 0), $file . '@' . $position);
    }

    /**
     * Tells whether a context record matches an occurrence exactly, and binds the record to that occurrence.
     *
     * @param int $position Byte offset of the claim comment in its source.
     * @param int $neighborPosition Byte offset of the neighboring comment in its source.
     */
    public function hasContext(string $file, int $line, string $label, string $comment, string $neighbor, int $position, int $neighborPosition): bool
    {
        return $this->consume(new ClaimRecord($file, $line, $label, $comment, $neighbor, 0), $file . '@' . $position . '@' . $neighborPosition);
    }

    /**
     * Returns an Unresolved diagnostic for every record that matched more than one distinct occurrence.
     *
     * A record is evidence about exactly one occurrence. When several distinct occurrences carry the same file, line,
     * label and comment (for example two switches on one source line), one record cannot tell them apart and is never
     * read as authorizing all of them: the run is non-success until the source is reformatted so that each occurrence
     * has its own line.
     *
     * @return list<Diagnostic>
     */
    public function ambiguous(): array
    {
        $diagnostics = [];
        foreach ($this->records as $record) {
            if (count($this->bound[$record->key()] ?? []) > 1) {
                $diagnostics[] = new Diagnostic(
                    Outcome::Unresolved,
                    'RECORD_AMBIGUOUS',
                    $record->file,
                    $record->line,
                    'Review record line ' . $record->recordLine . ' matches ' . count($this->bound[$record->key()]) . ' distinct occurrences and cannot attest any of them; give each occurrence its own line.',
                );
            }
        }

        return $diagnostics;
    }

    /**
     * Returns an Unresolved diagnostic for every record that no occurrence consumed.
     *
     * @return list<Diagnostic>
     */
    public function unused(): array
    {
        $diagnostics = [];
        foreach ($this->records as $record) {
            if (($this->bound[$record->key()] ?? []) === []) {
                $diagnostics[] = new Diagnostic(
                    Outcome::Unresolved,
                    'RECORD_UNUSED',
                    $record->file,
                    $record->line,
                    'Review record line ' . $record->recordLine . ' matches no occurrence and authorizes nothing; remove or correct it.',
                );
            }
        }

        return $diagnostics;
    }

    /**
     * Binds the record with the same identity to an occurrence, when it exists.
     */
    private function consume(ClaimRecord $probe, string $occurrence): bool
    {
        $key = $probe->key();
        if (!array_key_exists($key, $this->bound)) {
            return false;
        }
        $this->bound[$key][$occurrence] = true;

        return true;
    }

    /**
     * Returns why a split record line is malformed, or null when it is well formed.
     *
     * @param list<string> $fields
     */
    private static function problem(array $fields): ?string
    {
        if (count($fields) !== 4 && count($fields) !== 5) {
            return 'it has ' . count($fields) . ' fields instead of 4 or 5';
        }
        foreach ($fields as $position => $field) {
            if (trim($field) === '') {
                return 'field ' . ($position + 1) . ' is empty';
            }
        }
        if (preg_match('/^[1-9][0-9]*$/', $fields[1]) !== 1) {
            return 'the line field is not a positive integer';
        }
        if (str_starts_with($fields[0], '/') || str_contains($fields[0], '..')) {
            return 'the file field must be a relative path without parent segments';
        }

        return null;
    }
}
