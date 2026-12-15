<?php

namespace App\Import;

use SplFileObject;

/**
 * A spreadsheet saved as CSV (Excel "CSV UTF-8", Google Sheets "Download → CSV"): the first row
 * names the columns. Comma, semicolon or tab; a UTF-8 byte-order mark is dropped; empty lines
 * are skipped. Column names are matched loosely: "Family No.", "family_no" and "FAMILY NO" are one.
 */
final class CsvSheet
{
    public const MAX_ROWS = 5000;

    /**
     * @param  list<string>  $header  normalised column names
     * @param  list<array{line: int, cells: array<string, string>}>  $rows
     */
    private function __construct(public readonly array $header, public readonly array $rows, public readonly bool $truncated) {}

    public static function fromFile(string $path): self
    {
        $file = new SplFileObject($path, 'r');
        $first = (string) $file->fgets();
        $delimiter = collect([',', ';', "\t"])->sortByDesc(fn (string $d): int => substr_count($first, $d))->first();
        $file->rewind();
        $file->setFlags(SplFileObject::READ_CSV | SplFileObject::SKIP_EMPTY | SplFileObject::READ_AHEAD);
        $file->setCsvControl((string) $delimiter, '"', '');

        $header = null;
        $rows = [];
        $line = 0;
        $truncated = false;

        foreach ($file as $cells) {
            $line++;
            if (! is_array($cells) || $cells === [null]) {
                continue;
            }

            $cells = array_map(fn ($cell): string => trim((string) $cell), $cells);

            if ($header === null) {
                $cells[0] = preg_replace('/^\x{FEFF}/u', '', $cells[0]) ?? $cells[0];
                $header = array_map(self::normalise(...), $cells);

                continue;
            }

            if (implode('', $cells) === '') {
                continue;
            }

            if (count($rows) >= self::MAX_ROWS) {
                $truncated = true;
                break;
            }

            $named = [];
            foreach ($header as $i => $name) {
                if ($name !== '') {
                    $named[$name] = $cells[$i] ?? '';
                }
            }

            $rows[] = ['line' => $line, 'cells' => $named];
        }

        return new self($header ?? [], $rows, $truncated);
    }

    /**
     * "Family No." → "family_no", "Date of birth" → "date_of_birth".
     */
    public static function normalise(string $name): string
    {
        $name = mb_strtolower(trim($name));
        $name = preg_replace('/[^\p{L}\p{N}]+/u', '_', $name) ?? $name;

        return trim($name, '_');
    }
}
