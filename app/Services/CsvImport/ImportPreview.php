<?php

namespace App\Services\CsvImport;

/**
 * The result of checking an uploaded file row by row: what the preview shows, and, after a
 * confirm, what was imported (the valid rows).
 */
final class ImportPreview
{
    /**
     * @param  list<array{number: int, cells: array<string, string>, error: ?string}>  $rows  `number` is the spreadsheet row
     */
    public function __construct(public readonly string $token, public readonly array $rows) {}

    public function total(): int
    {
        return count($this->rows);
    }

    public function validCount(): int
    {
        return count(array_filter($this->rows, fn (array $row): bool => $row['error'] === null));
    }

    public function invalidCount(): int
    {
        return $this->total() - $this->validCount();
    }
}
