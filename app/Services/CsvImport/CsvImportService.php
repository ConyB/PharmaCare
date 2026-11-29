<?php

namespace App\Services\CsvImport;

use App\Models\User;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use LogicException;
use RuntimeException;
use Throwable;

/**
 * The shared CSV import: upload, preview, confirm. A module only supplies its own part (CsvImportModule).
 *
 * How it fits together:
 *  - store():   checks the file, keeps it on the private disk and records it in the session
 *               (token, path, user, organization, module, time). Nothing is imported.
 *  - preview(): re-reads that file and checks every row. It does this by running the real import
 *               inside a transaction that is ALWAYS rolled back, so duplicates are decided by the
 *               database's own unique index and the preview can never disagree with the confirm.
 *  - confirm(): re-reads the file again, re-checks every row and saves the valid ones in one
 *               transaction. The browser only sends the upload's token, never rows or paths.
 */
class CsvImportService
{
    /** Content types finfo may give a real CSV; text/* is accepted as well. The parser is the real check. */
    private const CSV_TYPES = ['application/csv', 'application/x-csv', 'application/vnd.ms-excel', 'application/x-empty', 'inode/x-empty'];

    public function __construct(private readonly CsvParser $parser) {}

    /**
     * Checks and keeps an uploaded file. Throws CsvImportException (shown inside the modal) when the FILE is bad.
     */
    public function store(CsvImportModule $module, User $user, mixed $file): void
    {
        $disk = $this->disk();

        if (! $file instanceof UploadedFile) {
            throw new CsvImportException('Choose a .csv file.');
        }

        if (! $file->isValid()) {
            throw new CsvImportException(match ($file->getError()) {
                UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'CSV file must be 2 MB or smaller.',
                UPLOAD_ERR_NO_FILE => 'Choose a .csv file.',
                default => 'The file could not be uploaded. Please try again.',
            });
        }

        // The extension and the content type are only a first filter (a browser can say anything).
        // What decides is the content: valid UTF-8, no NUL bytes and a clean parse, below.
        if (strtolower(pathinfo($file->getClientOriginalName(), PATHINFO_EXTENSION)) !== 'csv') {
            throw new CsvImportException('Choose a .csv file.');
        }

        $size = (int) $file->getSize();
        if ($size === 0) {
            throw new CsvImportException('The CSV file is empty.');
        }
        if ($size > CsvParser::MAX_BYTES) {
            throw new CsvImportException('CSV file must be 2 MB or smaller.');
        }

        $type = (string) $file->getMimeType();
        if (! str_starts_with($type, 'text/') && ! in_array($type, self::CSV_TYPES, true)) {
            throw new CsvImportException('Choose a .csv file.');
        }

        $contents = (string) file_get_contents($file->getRealPath());
        $this->parser->parse($contents, $module->columns());

        $this->purgeExpired($disk);

        $token = (string) Str::uuid();
        $path = config('csv_import.directory').'/'.now()->timestamp.'_'.$token.'.csv';

        // put() returns false when the disk could not write the file (and may throw, depending on the disk's
        // `throw` setting). Either way nothing is recorded, and the earlier pending upload is left untouched.
        try {
            $saved = $disk->put($path, $contents);
        } catch (Throwable $exception) {
            report($exception);
            $saved = null;
        }

        if ($saved !== true) {
            if ($saved === false) {
                report(new RuntimeException('The CSV import file could not be written to the import disk.'));
            }

            throw new CsvImportException('The file could not be uploaded. Please try again.');
        }

        // The replaced upload is deleted only now that the new file is safely stored.
        $this->discardRecordedUpload($module, $disk);

        session()->put($this->sessionKey($module), [
            'token' => $token,
            'path' => $path,
            'user_id' => $user->id,
            'organization_id' => $user->organization_id,
            'module' => $module->slug(),
            'uploaded_at' => now()->timestamp,
        ]);
    }

    /**
     * What the list page needs to draw the import modal: whether to open it, the preview, an error.
     * The page asks only after an upload or a refused confirm (a flash value); a preview that cannot
     * be prepared is reported and shown as a plain message, never as an error page.
     *
     * @return array{open: bool, preview: ?ImportPreview, error: ?string}
     */
    public function pageState(CsvImportModule $module, User $user): array
    {
        $show = (session('csv_import_open') ?? [])[$module->slug()] ?? null;
        $state = ['open' => $show !== null, 'preview' => null, 'error' => null];

        if ($show === 'preview') {
            try {
                $state['preview'] = $this->preview($module, $user);
            } catch (CsvImportException $exception) {
                $state['error'] = $exception->getMessage();
            } catch (Throwable $exception) {
                report($exception);
                $state['error'] = 'The preview could not be prepared. Please upload the file again.';
            }
        }

        return $state;
    }

    /**
     * Checks every row of the recorded upload without saving anything. Exceptions other than a bad
     * file are NOT caught here.
     */
    public function preview(CsvImportModule $module, User $user): ImportPreview
    {
        $upload = $this->recordedUpload($module, $user);
        $rows = $this->readRows($module, $upload);

        // The rollback must happen whatever goes wrong half way, so it sits in `finally`.
        DB::beginTransaction();

        try {
            return $this->process($module, $user, $upload['token'], $rows);
        } finally {
            DB::rollBack();
        }
    }

    /**
     * Imports the valid rows of the recorded upload in one transaction and returns what was imported.
     *
     * @throws CsvImportException
     */
    public function confirm(CsvImportModule $module, User $user, string $token): ImportPreview
    {
        // A repeated confirm (a double click, a second tab) must say "already imported", not "expired",
        // so the marker is checked before the session record, which may already be gone.
        $this->refuseIfDone($token);

        $lock = Cache::lock('csv-import:'.$token, 120);
        if (! $lock->get()) {
            throw new CsvImportException('This import is already being processed.', 'done');
        }

        try {
            // The request that held the lock may have finished between the first check and the lock.
            $this->refuseIfDone($token);

            $upload = $this->recordedUpload($module, $user);
            if (! hash_equals($upload['token'], $token)) {
                throw new CsvImportException('A newer file has been uploaded. Review the latest preview before importing.', 'stale');
            }

            $rows = $this->readRows($module, $upload);

            try {
                // Retried (up to 3 times) if MySQL reports a deadlock; every other error ends the import.
                $result = DB::transaction(fn (): ImportPreview => $this->process($module, $user, $token, $rows), 3);
            } catch (Throwable $exception) {
                report($exception);

                throw new CsvImportException('The import could not be completed. Nothing was saved. Please try again.');
            }

            if ($result->validCount() === 0) {
                throw new CsvImportException('There are no valid rows to import.');
            }

            $this->disk()->delete($upload['path']);
            session()->forget($this->sessionKey($module));
            Cache::put($this->doneKey($token), true, now()->addMinutes($this->minutes()));

            return $result;
        } finally {
            $lock->release();
        }
    }

    /**
     * Runs the rows through the module in the open transaction: a row is checked, then created, so a
     * later row sees the earlier ones. Only a unique-index violation is caught (that row is a duplicate);
     * a deadlock or any other error stops the whole run.
     *
     * @param  list<array{number: int, cells: array<string, string>, tooManyValues: bool}>  $rows
     */
    private function process(CsvImportModule $module, User $user, string $token, array $rows): ImportPreview
    {
        $results = [];

        foreach ($rows as $row) {
            $error = null;

            if ($row['tooManyValues']) {
                $error = 'This row has more values than column headers.';
            } else {
                $checked = $module->validateRow($row['cells'], $user);
                $error = $checked['error'];

                if ($error === null) {
                    try {
                        $module->createRecord($checked['values'], $user);
                    } catch (UniqueConstraintViolationException) {
                        $error = $module->duplicateMessage();
                    }
                }
            }

            $results[] = ['number' => $row['number'], 'cells' => $row['cells'], 'error' => $error];
        }

        return new ImportPreview($token, $results);
    }

    /**
     * The upload this session recorded for the module, if it belongs to this user and organization,
     * is for this module and is still fresh. Otherwise it is forgotten and the person is told.
     *
     * @return array{token: string, path: string, user_id: int, organization_id: int, module: string, uploaded_at: int}
     *
     * @throws CsvImportException
     */
    private function recordedUpload(CsvImportModule $module, User $user): array
    {
        $key = $this->sessionKey($module);
        $upload = session($key);

        $valid = is_array($upload)
            && ($upload['user_id'] ?? null) === $user->id
            && ($upload['organization_id'] ?? null) === $user->organization_id
            && ($upload['module'] ?? null) === $module->slug()
            && is_string($upload['token'] ?? null)
            && is_string($upload['path'] ?? null)
            && str_starts_with($upload['path'], config('csv_import.directory').'/');

        if (! $valid) {
            session()->forget($key);

            throw new CsvImportException('There is no file to import. Upload a CSV file first.', 'expired');
        }

        if (now()->timestamp - (int) $upload['uploaded_at'] > $this->minutes() * 60) {
            $this->disk()->delete($upload['path']);
            session()->forget($key);

            throw new CsvImportException('This upload has expired. Upload the file again.', 'expired');
        }

        return $upload;
    }

    /**
     * @param  array{token: string, path: string}  $upload
     * @return list<array{number: int, cells: array<string, string>, tooManyValues: bool}>
     *
     * @throws CsvImportException
     */
    private function readRows(CsvImportModule $module, array $upload): array
    {
        $disk = $this->disk();

        if (! $disk->exists($upload['path'])) {
            session()->forget($this->sessionKey($module));

            throw new CsvImportException('This upload has expired. Upload the file again.', 'expired');
        }

        return $this->parser->parse((string) $disk->get($upload['path']), $module->columns());
    }

    private function refuseIfDone(string $token): void
    {
        if (Cache::has($this->doneKey($token))) {
            throw new CsvImportException('This file has already been imported.', 'done');
        }
    }

    /** A replacement upload deletes the file this session uploaded before. */
    private function discardRecordedUpload(CsvImportModule $module, Filesystem $disk): void
    {
        $previous = session($this->sessionKey($module));

        if (is_array($previous) && is_string($previous['path'] ?? null) && str_starts_with($previous['path'], config('csv_import.directory').'/')) {
            $disk->delete($previous['path']);
        }
    }

    /**
     * Deletes expired CSV files of every user. The upload time is part of the file name, so no file
     * has to be opened; names that do not look like ours are left alone. There is no scheduler:
     * this runs whenever someone uploads a CSV.
     */
    private function purgeExpired(Filesystem $disk): void
    {
        foreach ($disk->files(config('csv_import.directory')) as $path) {
            if (preg_match('/\/(\d{9,})_[0-9a-f-]{36}\.csv$/', $path, $match) && now()->timestamp - (int) $match[1] > $this->minutes() * 60) {
                $disk->delete($path);
            }
        }
    }

    /**
     * The private disk. The default disk is never assumed to be private (on Laravel Cloud it may be a
     * public bucket), so a public disk is refused.
     */
    private function disk(): Filesystem
    {
        $name = (string) config('csv_import.disk');

        if ($name === 'public' || config("filesystems.disks.{$name}.visibility") === 'public' || config("filesystems.disks.{$name}") === null) {
            throw new LogicException('CSV_IMPORT_DISK must name a private disk.');
        }

        return Storage::disk($name);
    }

    private function minutes(): int
    {
        return (int) config('csv_import.expires_after_minutes');
    }

    private function sessionKey(CsvImportModule $module): string
    {
        return 'csv_import.'.$module->slug();
    }

    private function doneKey(string $token): string
    {
        return 'csv-import-done:'.$token;
    }
}
