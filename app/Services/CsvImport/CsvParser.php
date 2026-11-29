<?php

namespace App\Services\CsvImport;

use App\Support\Text;

/**
 * Turns the text of an uploaded CSV file into rows, or throws a CsvImportException that says what
 * is wrong with the FILE (row rules belong to the module). It has no database and no storage.
 *
 * PHP's fgetcsv() / str_getcsv() are not used on purpose: they accept `a"b` and `"x"y` without
 * complaint. This is a port of the frozen prototype's parser (public/assets/js/csv-import.js),
 * a small state machine that rejects those files with the prototype's messages.
 */
class CsvParser
{
    public const MAX_BYTES = 2 * 1024 * 1024;

    public const MAX_ROWS = 1000;

    /**
     * `number` is the row number in a spreadsheet: the header is row 1 and blank rows are counted,
     * so it matches what Excel shows (the frozen prototype skipped blank rows when numbering).
     *
     * @param  array<string, bool>  $columns  every column the module accepts, name => required
     * @return list<array{number: int, cells: array<string, string>, tooManyValues: bool}>
     *
     * @throws CsvImportException
     */
    public function parse(string $contents, array $columns): array
    {
        if (strlen($contents) > self::MAX_BYTES) {
            throw new CsvImportException('CSV file must be 2 MB or smaller.');
        }

        // Valid UTF-8 text has no NUL bytes in practice; a renamed Excel or zip file does.
        // Bytes are scanned below, which is safe only because the text is known to be UTF-8:
        // a quote, comma or line break byte never appears inside a multi-byte character.
        if (str_contains($contents, "\0") || ! mb_check_encoding($contents, 'UTF-8')) {
            throw new CsvImportException('The CSV file must be saved as CSV UTF-8.');
        }

        $filled = $this->filledRecords(str_starts_with($contents, "\xEF\xBB\xBF") ? substr($contents, 3) : $contents);

        if ($filled === []) {
            throw new CsvImportException('The CSV file is empty.');
        }

        [, $headerCells] = array_shift($filled);
        $headers = array_map(fn (string $cell): string => mb_strtolower(Text::trim($cell)), $headerCells);

        if (count(array_unique($headers)) !== count($headers)) {
            throw new CsvImportException('CSV column headers must be unique.');
        }

        $missing = array_keys(array_filter($columns, fn (bool $required, string $name): bool => $required && ! in_array($name, $headers, true), ARRAY_FILTER_USE_BOTH));
        if ($missing !== []) {
            throw new CsvImportException('Missing required column'.(count($missing) === 1 ? '' : 's').': '.implode(', ', $missing).'.');
        }

        $unsupported = array_values(array_filter($headers, fn (string $name): bool => ! array_key_exists($name, $columns)));
        if ($unsupported !== []) {
            throw new CsvImportException('Unsupported column'.(count($unsupported) === 1 ? '' : 's').': '.implode(', ', $unsupported).'.');
        }

        if (count($filled) > self::MAX_ROWS) {
            throw new CsvImportException('CSV files may contain at most 1,000 data rows.');
        }

        return array_map(function (array $record) use ($columns, $headers): array {
            [$number, $cells] = $record;
            $row = [];

            foreach (array_keys($columns) as $name) {
                $position = array_search($name, $headers, true);
                $row[$name] = $position === false ? '' : Text::trim($cells[$position] ?? '');
            }

            return ['number' => $number, 'cells' => $row, 'tooManyValues' => count($cells) > count($headers)];
        }, $filled);
    }

    /**
     * Splits the text into records of cells and returns only the FILLED ones (a record with some text),
     * each with its spreadsheet row number. Blank records are counted for the numbering but never kept:
     * a 2 MB file of line breaks would otherwise hold two million records in memory. Reading stops as soon
     * as there are more records than the header plus MAX_ROWS rows, because the file is refused anyway
     * (so a malformed quote after that point is not looked for).
     *
     * @return list<array{0: int, 1: list<string>}>
     *
     * @throws CsvImportException
     */
    private function filledRecords(string $text): array
    {
        $filled = [];
        $row = 0;
        $record = [];
        $field = '';
        $quoted = false;
        $afterQuote = false;

        // Ends the current record. Returns true when the file already has too many rows to be accepted.
        $endRecord = function () use (&$filled, &$row, &$record, &$field, &$afterQuote): bool {
            $record[] = $field;
            $row++;

            if ($record !== ['']) {
                foreach ($record as $cell) {
                    if (Text::trim($cell) !== '') {
                        $filled[] = [$row, $record];
                        break;
                    }
                }
            }

            $record = [];
            $field = '';
            $afterQuote = false;

            return count($filled) > self::MAX_ROWS + 1;
        };

        $length = strlen($text);

        for ($i = 0; $i < $length; $i++) {
            $char = $text[$i];
            $next = $text[$i + 1] ?? '';

            if ($quoted) {
                if ($char === '"' && $next === '"') {
                    $field .= '"';
                    $i++;
                } elseif ($char === '"') {
                    $quoted = false;
                    $afterQuote = true;
                } else {
                    $field .= $char;
                }
            } elseif ($afterQuote) {
                if ($char === ',') {
                    $record[] = $field;
                    $field = '';
                    $afterQuote = false;
                } elseif ($char === "\n" || $char === "\r") {
                    if ($char === "\r" && $next === "\n") {
                        $i++;
                    }
                    if ($endRecord()) {
                        return $filled;
                    }
                } elseif ($char !== ' ' && $char !== "\t") {
                    throw new CsvImportException('Invalid text after a quoted CSV value.');
                }
            } elseif ($char === '"') {
                // A quote may only open a value, never appear in the middle of one.
                if (Text::trim($field) !== '') {
                    throw new CsvImportException('Unexpected quote in a CSV value.');
                }
                $field = '';
                $quoted = true;
            } elseif ($char === ',') {
                $record[] = $field;
                $field = '';
            } elseif ($char === "\n" || $char === "\r") {
                if ($char === "\r" && $next === "\n") {
                    $i++;
                }
                if ($endRecord()) {
                    return $filled;
                }
            } else {
                $field .= $char;
            }
        }

        if ($quoted) {
            throw new CsvImportException('A quoted CSV value is not closed.');
        }

        if ($field !== '' || $record !== [] || $afterQuote) {
            $endRecord();
        }

        return $filled;
    }
}
