<?php

namespace App\Services\CsvImport;

use App\Models\User;

/**
 * What a module supplies to use the shared CSV import (AGENTS.md "CSV Import Contract"). The parser,
 * the preview, the confirm step, the storage and the template download are shared; a module only says
 * which columns it has, who may import, how a row is checked and how a record is created.
 *
 * To add a module: write one class like CategoryCsvImport, add it to `modules` in config/csv_import.php,
 * and put <x-csv-import-modal> and the two header buttons on its list page.
 */
interface CsvImportModule
{
    /** URL and session name, for example `categories`. */
    public function slug(): string;

    /** Plural name for the screen, for example `Categories` ("Import Categories CSV"). */
    public function title(): string;

    /** Singular name for the success toast, for example `category`. */
    public function singular(): string;

    /**
     * Every accepted column, in the order of the template: name => required.
     *
     * @return array<string, bool>
     */
    public function columns(): array;

    /**
     * The columns shown in the preview table.
     *
     * @return list<string>
     */
    public function previewColumns(): array;

    public function helpText(): string;

    /** The route name of the module's list page, where the import modal lives. */
    public function indexRoute(): string;

    /** The module's Add permission (ROLE_PERMISSION_MATRIX.md). Used for the upload, the confirm and the template. */
    public function authorize(User $user): bool;

    /**
     * Checks one row with the same rules as the module's Add form and returns the cleaned values,
     * or the FIRST error message. $cells holds every column, trimmed, as text. Duplicates are
     * checked here too, against saved records and against the rows created before this one.
     *
     * @param  array<string, string>  $cells
     * @return array{values: array<string, mixed>, error: ?string}
     */
    public function validateRow(array $cells, User $user): array;

    /**
     * Creates one record from the values validateRow() returned.
     *
     * MUST ONLY WRITE TO THE DATABASE: no files, no mail, no events, no jobs. The preview runs this
     * method for every row inside a transaction that is always rolled back, and only a database
     * rollback can undo it. The organization comes from $user, never from the file.
     *
     * @param  array<string, mixed>  $values
     */
    public function createRecord(array $values, User $user): void;

    /** Shown for a row whose insert hits the unique index (a duplicate that appeared at the last moment). */
    public function duplicateMessage(): string;
}
