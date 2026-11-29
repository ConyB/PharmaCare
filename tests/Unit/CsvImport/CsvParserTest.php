<?php

use App\Services\CsvImport\CsvImportException;
use App\Services\CsvImport\CsvParser;

const CSV_COLUMNS = ['name' => true, 'description' => false, 'status' => false];

function parseCsv(string $contents): array
{
    return (new CsvParser)->parse($contents, CSV_COLUMNS);
}

/** The message of the CsvImportException that parsing this text throws. */
function csvFileError(string $contents): string
{
    try {
        parseCsv($contents);
    } catch (CsvImportException $exception) {
        return $exception->getMessage();
    }

    return 'NO ERROR';
}

test('rows come back keyed by column with trimmed text and spreadsheet row numbers', function () {
    $rows = parseCsv("name,description,status\n Pain Relief , for aches ,Active\nCough,,\n");

    expect($rows)->toHaveCount(2)
        ->and($rows[0])->toBe(['number' => 2, 'cells' => ['name' => 'Pain Relief', 'description' => 'for aches', 'status' => 'Active'], 'tooManyValues' => false])
        ->and($rows[1]['number'])->toBe(3)
        ->and($rows[1]['cells'])->toBe(['name' => 'Cough', 'description' => '', 'status' => '']);
});

test('a BOM, CRLF, LF and a lone CR are all accepted', function (string $text) {
    expect(parseCsv($text))->toHaveCount(2)->and(parseCsv($text)[1]['cells']['name'])->toBe('B');
})->with([
    'BOM' => ["\xEF\xBB\xBFname\nA\nB\n"],
    'CRLF' => ["name\r\nA\r\nB\r\n"],
    'LF' => ["name\nA\nB"],
    'CR' => ["name\rA\rB\r"],
]);

test('quoted commas, quotes and line breaks stay inside the value', function () {
    $rows = parseCsv("name,description\n\"Hello, World\",\"say \"\"hi\"\"\nthen leave\"\n");

    expect($rows[0]['cells']['name'])->toBe('Hello, World')
        ->and($rows[0]['cells']['description'])->toBe("say \"hi\"\nthen leave");
});

test('blank lines are skipped but still counted, so the row number matches the spreadsheet', function () {
    $rows = parseCsv("name\n\nA\n   \n,\nB\n");

    expect(array_column($rows, 'number'))->toBe([3, 6])->and(array_column(array_column($rows, 'cells'), 'name'))->toBe(['A', 'B']);
});

test('a quoted value with a line break is one row, as in a spreadsheet', function () {
    $rows = parseCsv("name\n\"A\nB\"\nC\n");

    expect(array_column($rows, 'number'))->toBe([2, 3]);
});

test('headers are trimmed and case-insensitive, and may come in any order', function () {
    $rows = parseCsv(" STATUS , Name \nInactive,A\n");

    expect($rows[0]['cells'])->toBe(['name' => 'A', 'description' => '', 'status' => 'Inactive']);
});

test('a row with extra values is flagged and a row with fewer values is padded', function () {
    $rows = parseCsv("name,description\nA,b,c\nB\n");

    expect($rows[0]['tooManyValues'])->toBeTrue()->and($rows[1]['tooManyValues'])->toBeFalse()->and($rows[1]['cells']['description'])->toBe('');
});

test('a header-only file has no rows and no error', function () {
    expect(parseCsv("name,description,status\r\n"))->toBe([]);
});

test('malformed quotes are rejected with the prototype messages', function (string $text, string $message) {
    expect(csvFileError($text))->toBe($message);
})->with([
    'a quote in the middle of a value' => ["name\nab\"c\n", 'Unexpected quote in a CSV value.'],
    'text after a closing quote' => ["name\n\"abc\"def\n", 'Invalid text after a quoted CSV value.'],
    'a quote that never closes' => ["name\n\"abc\n", 'A quoted CSV value is not closed.'],
    'text after a quote then a comma' => ["name,description\n\"a\"x,b\n", 'Invalid text after a quoted CSV value.'],
]);

test('spaces after a closing quote are allowed', function () {
    expect(parseCsv("name,description\n\"A\" , b\n")[0]['cells']['name'])->toBe('A');
});

test('a file that is not valid UTF-8 is rejected', function () {
    expect(csvFileError("name\nCaf\xE9\n"))->toBe('The CSV file must be saved as CSV UTF-8.');
});

test('a file with a NUL byte is rejected', function () {
    expect(csvFileError("name\nA\0B\n"))->toBe('The CSV file must be saved as CSV UTF-8.');
});

test('plain ASCII text is valid UTF-8, so a file saved as plain CSV from Excel can be fine', function () {
    expect(parseCsv("name,description\r\nAntacids,For heartburn\r\n"))->toHaveCount(1);
});

test('empty files and files with only blank rows are rejected', function (string $text) {
    expect(csvFileError($text))->toBe('The CSV file is empty.');
})->with([[''], ["\n\n"], [" , \n,\n"]]);

test('header problems are rejected with the prototype messages', function (string $text, string $message) {
    expect(csvFileError($text))->toBe($message);
})->with([
    'duplicate headers' => ["name,Name\nA,B\n", 'CSV column headers must be unique.'],
    'a missing required column' => ["description\nA\n", 'Missing required column: name.'],
    'one unsupported column' => ["name,colour\nA,red\n", 'Unsupported column: colour.'],
    'several unsupported columns' => ["name,colour,size\nA,r,s\n", 'Unsupported columns: colour, size.'],
]);

test('several missing required columns are named in the plural', function () {
    expect((fn () => (new CsvParser)->parse("description\nA\n", ['name' => true, 'unit' => true, 'description' => false]))->__invoke())->toBeNull();
})->throws(CsvImportException::class, 'Missing required columns: name, unit.');

test('exactly 1,000 data rows are accepted and 1,001 are rejected', function () {
    $rows = fn (int $count): string => "name\n".implode("\n", array_map(fn (int $number): string => 'Row '.$number, range(1, $count)))."\n";

    expect(parseCsv($rows(1000)))->toHaveCount(1000)->and(csvFileError($rows(1001)))->toBe('CSV files may contain at most 1,000 data rows.');
});

test('exactly 2 MB is accepted and one byte more is rejected', function () {
    $base = "name\nA\n";

    expect(parseCsv($base.str_repeat(' ', CsvParser::MAX_BYTES - strlen($base))))->toHaveCount(1)
        ->and(csvFileError($base.str_repeat(' ', CsvParser::MAX_BYTES - strlen($base) + 1)))->toBe('CSV file must be 2 MB or smaller.');
});

/** Peak memory, in MB, used while parsing this text. */
function peakMegabytesParsing(string $contents): float
{
    memory_reset_peak_usage();
    $before = memory_get_usage();
    parseCsv($contents);

    return (memory_get_peak_usage() - $before) / 1024 / 1024;
}

test('a file just under 2 MB of blank lines after the header is parsed with little memory', function (string $lineBreak) {
    $header = "name\n";
    $contents = $header.str_repeat($lineBreak, intdiv(CsvParser::MAX_BYTES - strlen($header) - 10, strlen($lineBreak)));

    expect(strlen($contents))->toBeLessThan(CsvParser::MAX_BYTES)->toBeGreaterThan(CsvParser::MAX_BYTES - 20)
        ->and(parseCsv($contents))->toBe([])
        ->and(peakMegabytesParsing($contents))->toBeLessThan(32);
})->with(['LF' => ["\n"], 'CRLF' => ["\r\n"], 'commas only' => [",\n"]]);

test('blank lines before a data row are counted in its row number, with little memory', function (string $lineBreak) {
    $header = "name\n";
    $blanks = intdiv(CsvParser::MAX_BYTES - strlen($header) - 10, strlen($lineBreak));
    $contents = $header.str_repeat($lineBreak, $blanks)."Late\n";
    $rows = parseCsv($contents);

    expect($rows)->toHaveCount(1)
        // Row 1 is the header, rows 2 to $blanks + 1 are blank, so the data row is the next one.
        ->and($rows[0]['number'])->toBe($blanks + 2)
        ->and($rows[0]['cells']['name'])->toBe('Late')
        ->and(peakMegabytesParsing($contents))->toBeLessThan(32);
})->with(['LF' => ["\n"], 'CRLF' => ["\r\n"]]);

test('reading stops once there are more rows than allowed, so the row limit is reported first', function () {
    $rows = "name\n".implode("\n", array_map(fn (int $number): string => 'Row '.$number, range(1, 1001)))."\n";

    expect(csvFileError($rows."\"never closed\n"))->toBe('CSV files may contain at most 1,000 data rows.');
    // With exactly 1,000 rows the later quote is still found.
    expect(csvFileError("name\n".implode("\n", array_map(fn (int $number): string => 'Row '.$number, range(1, 1000)))."\n\"never closed\n"))
        ->toBe('A quoted CSV value is not closed.');
});
