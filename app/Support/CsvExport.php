<?php

namespace App\Support;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The CSV file of a report (L17C, plan D26 decisions 7 and 13): a UTF-8 BOM, the header row, then one line per row of the
 * report's query, comma separated, "\r\n" line endings, streamed to the browser while the rows are still being read.
 * Read-only: it reads a query it is handed and writes nothing but the response.
 */
class CsvExport
{
    /** How many rows are turned into models (and have their names loaded) at a time. */
    public const CHUNK = 500;

    /** The date formats of the files: sortable in a spreadsheet (deliberate difference from the screen's "d M Y g:i A"). */
    public const DATE_TIME = 'Y-m-d H:i';

    public const DATE = 'Y-m-d';

    /**
     * Excel and the other spreadsheet programs treat a cell starting with one of these as a formula (or as the start of
     * one: a tab or a carriage return before "=" is skipped by some of them).
     */
    private const FORMULA_STARTS = ['=', '+', '-', '@', "\t", "\r"];

    /**
     * The download of every row of $rows, in its order.
     *
     * $columns: column title => the cell of a row (a string or an int). $rows: the report's whole sorted query, the SAME
     * query its page reads 8 rows of (the report classes' ...Rows() methods), so the file can never disagree with the page.
     *
     * @param  array<string, Closure(Model): (string|int)>  $columns
     */
    public static function download(string $fileName, array $columns, Builder $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($columns, $rows): void {
            $out = fopen('php://output', 'w');

            // The byte order mark tells Excel the file is UTF-8; without it a name with an accent ("Paracétamol") opens
            // garbled. CsvParser strips it again when a file is imported.
            fwrite($out, "\xEF\xBB\xBF");
            self::line($out, array_keys($columns));

            // cursor() runs the report's query ONCE (the page's SQL without the LIMIT). lazy() and chunk() would page it
            // with OFFSET, running the whole UNION and its sort again for every chunk, and lazyById() cannot keep the
            // report's order. cursor() loads no relation, so the names (customer, medicine, branch...) are loaded per
            // chunk of rows with the page's own eager loads: a few queries per 500 rows, never one per row.
            //
            // Loading names while the cursor is still open works only because the cursor's result is already fully read:
            // PDO's MySQL driver buffers the whole result before the first row is handed over (the default), so the
            // connection is free for the eager-load queries. That buffer counts against memory_limit (measured in D26).
            foreach ($rows->cursor()->chunk(self::CHUNK) as $chunk) {
                foreach ($rows->eagerLoadRelations($chunk->all()) as $row) {
                    self::line($out, array_map(fn (Closure $cell): string|int => $cell($row), $columns));
                }

                flush();
            }

            fclose($out);
        }, null, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            // Written like the import template's download (CsvImportController::template()). The name is built by the
            // report from lower-case letters, digits and hyphens only, so it never needs escaping.
            'Content-Disposition' => 'attachment; filename="'.$fileName.'"',
        ]);
    }

    /**
     * A cell as it is written. Text that starts like a formula gets a leading apostrophe, so no text from the database (a
     * customer, medicine, supplier or branch name, a reference, an invoice or batch number) can run as a formula when the
     * file is opened in a spreadsheet.
     *
     * Only TEXT is checked. Every number is written by the report itself: a quantity is an int (never touched), money is
     * MySQL's DECIMAL text of a non-negative amount ("2500.00") and a date starts with its year, so both always start with
     * a digit and the check never changes them. A text that merely looks negative ("-5" as an invoice number) is still text
     * from a user and IS prefixed.
     */
    public static function cell(string|int $value): string|int
    {
        if (is_string($value) && $value !== '' && in_array($value[0], self::FORMULA_STARTS, true)) {
            return "'".$value;
        }

        return $value;
    }

    /**
     * One line: comma separated, a field quoted only when it needs it (a comma, a quote, a line break) with its quotes
     * doubled, "\r\n" at the end (the frozen reports.js line ending). No escape character: a backslash is plain text in CSV.
     *
     * @param  resource  $out
     * @param  list<string|int>  $cells
     */
    private static function line($out, array $cells): void
    {
        fputcsv($out, array_map(self::cell(...), $cells), ',', '"', '', "\r\n");
    }
}
