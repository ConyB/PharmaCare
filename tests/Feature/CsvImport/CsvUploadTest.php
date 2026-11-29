<?php

use App\Models\MedicineCategory;
use App\Services\CsvImport\CategoryCsvImport;
use App\Services\CsvImport\CsvImportException;
use App\Services\CsvImport\CsvImportService;
use App\Services\CsvImport\CsvParser;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    [$this->admin, $this->organization] = signedInAdministrator();
});

function uploadCategories(object $test, string $content, string $name = 'categories.csv')
{
    return $test->post(route('imports.upload', 'categories'), ['file' => csvUpload($content, $name)]);
}

/** The text under the import modal's file input after the redirect, or '' when there is none. */
function importError(object $test): string
{
    $html = $test->get(route('categories.index'))->assertOk()->getContent();
    preg_match('/<div class="alert alert-danger py-2 mb-3" role="alert">(.*?)<\/div>/s', $html, $match);

    return html_entity_decode($match[1] ?? '');
}

test('a good upload is kept on the private disk and recorded for this user, organization and module', function () {
    uploadCategories($this, "name\nAntibiotics\n")->assertRedirect(route('categories.index'))->assertSessionHas('csv_import_open', ['categories' => 'preview']);

    $record = session('csv_import.categories');
    $files = Storage::disk('local')->allFiles('csv-imports');

    expect($files)->toHaveCount(1)
        ->and($files[0])->toBe($record['path'])
        ->and($record['path'])->toMatch('/^csv-imports\/\d+_[0-9a-f-]{36}\.csv$/')
        ->and($record['user_id'])->toBe($this->admin->id)
        ->and($record['organization_id'])->toBe($this->organization->id)
        ->and($record['module'])->toBe('categories')
        ->and(Storage::disk('local')->get($record['path']))->toBe("name\nAntibiotics\n")
        ->and(MedicineCategory::count())->toBe(0);
});

test('the client file name is never used for the stored file', function () {
    uploadCategories($this, "name\nA\n", '../../evil name.csv');

    expect(session('csv_import.categories.path'))->not->toContain('evil')->not->toContain('..');
});

test('the page reopens the import modal with the preview, row numbers and totals', function () {
    uploadCategories($this, "name,description,status\nGood,,\n\nGood,again,\nBad status,,Pending\n")->assertRedirect();

    $html = $this->get(route('categories.index'))->getContent();

    expect($html)->toMatch('/id="csv-import"[^>]*data-reopen/')
        ->and($html)->toContain('3 total · 1 valid · 2 invalid')
        ->and($html)->toContain('A category with this name already exists.')
        ->and($html)->toContain('Choose a valid status.')
        ->and($html)->toMatch('/<td>2<\/td>/')   // the first data row
        ->and($html)->toMatch('/<td>5<\/td>/')   // after one blank row, as in a spreadsheet
        ->and($html)->toContain('Import Categories');
});

test('preview text is escaped', function () {
    uploadCategories($this, "name\n<script>alert(1)</script>\n")->assertRedirect();

    $this->get(route('categories.index'))->assertDontSee('<script>alert(1)</script>', false)->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false);
});

test('a page loaded later does not open the modal again', function () {
    uploadCategories($this, "name\nA\n");
    $this->get(route('categories.index'));

    expect($this->get(route('categories.index'))->getContent())->not->toContain('data-reopen');
});

test('each file-level problem shows its message inside the modal and not the highlighted-fields toast', function (string $content, string $message) {
    uploadCategories($this, $content)->assertRedirect(route('categories.index'));

    expect(importError($this))->toBe($message);
    expect(Storage::disk('local')->allFiles())->toBe([])->and(session('csv_import.categories'))->toBeNull();
})->with([
    'empty' => ["\n", 'The CSV file is empty.'],
    'duplicate headers' => ["name,name\nA,B\n", 'CSV column headers must be unique.'],
    'missing column' => ["description\nA\n", 'Missing required column: name.'],
    'unsupported column' => ["name,colour\nA,red\n", 'Unsupported column: colour.'],
    'too many rows' => ["name\n".str_repeat("A\n", 1001), 'CSV files may contain at most 1,000 data rows.'],
    'malformed quote' => ["name\nab\"c\n", 'Unexpected quote in a CSV value.'],
    'not utf-8' => ["name\nCaf\xE9\n", 'The CSV file must be saved as CSV UTF-8.'],
]);

test('the error toast for highlighted fields is not shown for a file problem', function () {
    uploadCategories($this, "description\nA\n");

    $this->get(route('categories.index'))->assertDontSee('Please correct the highlighted fields.');
});

test('a file that is not a csv is rejected, whatever it is called', function (string $name, string $content) {
    uploadCategories($this, $content, $name)->assertRedirect(route('categories.index'));

    expect(importError($this))->toBe('Choose a .csv file.')->and(Storage::disk('local')->allFiles())->toBe([]);
})->with([
    'wrong extension' => ['categories.txt', "name\nA\n"],
    'no extension' => ['categories', "name\nA\n"],
]);

test('a pdf called csv is refused by its real content type, not its name', function () {
    // A real UploadedFile, so finfo reads the content (the test fake reports a type from the file name).
    $path = tempnam(sys_get_temp_dir(), 'csv');
    file_put_contents($path, '%PDF-1.4
1 0 obj
<< >>
endobj
');

    $this->post(route('imports.upload', 'categories'), ['file' => new UploadedFile($path, 'categories.csv', 'text/csv', null, true)])->assertRedirect();

    expect(importError($this))->toBe('Choose a .csv file.')->and(Storage::disk('local')->allFiles())->toBe([]);
    @unlink($path);
});

test('an upload with no file at all is rejected', function () {
    $this->post(route('imports.upload', 'categories'))->assertRedirect(route('categories.index'));

    expect(importError($this))->toBe('Choose a .csv file.');
});

test('an empty file says the file is empty', function () {
    uploadCategories($this, '')->assertRedirect();

    expect(importError($this))->toBe('The CSV file is empty.');
});

test('a file exactly 2 MB is accepted and one byte more is not', function () {
    $base = "name\nA\n";

    uploadCategories($this, $base.str_repeat(' ', CsvParser::MAX_BYTES - strlen($base)))->assertSessionHas('csv_import_open', ['categories' => 'preview']);
    expect(session('csv_import.categories'))->not->toBeNull();

    uploadCategories($this, $base.str_repeat(' ', CsvParser::MAX_BYTES - strlen($base) + 1));
    expect(importError($this))->toBe('CSV file must be 2 MB or smaller.');
});

test('exactly 1,000 rows are accepted', function () {
    uploadCategories($this, "name\n".implode("\n", array_map(fn (int $n): string => 'Row '.$n, range(1, 1000)))."\n")
        ->assertSessionHas('csv_import_open', ['categories' => 'preview']);

    $this->get(route('categories.index'))->assertSee('1000 total · 1000 valid · 0 invalid');
    expect(MedicineCategory::count())->toBe(0);
});

test('a file PHP itself refused for size gets the 2 MB message', function () {
    $path = tempnam(sys_get_temp_dir(), 'csv');
    $file = new UploadedFile($path, 'categories.csv', 'text/csv', UPLOAD_ERR_INI_SIZE, true);

    $this->post(route('imports.upload', 'categories'), ['file' => $file])->assertRedirect();

    expect(importError($this))->toBe('CSV file must be 2 MB or smaller.');
    @unlink($path);
});

test('a type that finfo reports for csv files from Excel is accepted: the parser is the real check', function () {
    $path = tempnam(sys_get_temp_dir(), 'csv');
    file_put_contents($path, "name\nA\n");
    $file = new class($path, 'categories.csv', 'text/csv', null, true) extends UploadedFile
    {
        public function getMimeType(): ?string
        {
            return 'application/vnd.ms-excel';
        }
    };

    app(CsvImportService::class)->store(app(CategoryCsvImport::class), $this->admin, $file);

    expect(session('csv_import.categories'))->not->toBeNull();
    @unlink($path);
});

test('an unrelated type is refused by the service even with a csv name', function () {
    $path = tempnam(sys_get_temp_dir(), 'csv');
    file_put_contents($path, "name\nA\n");
    $file = new class($path, 'categories.csv', 'text/csv', null, true) extends UploadedFile
    {
        public function getMimeType(): ?string
        {
            return 'application/octet-stream';
        }
    };

    expect(fn () => app(CsvImportService::class)->store(app(CategoryCsvImport::class), $this->admin, $file))
        ->toThrow(CsvImportException::class, 'Choose a .csv file.');
    @unlink($path);
});

test('a rejected file leaves the earlier upload alone', function () {
    uploadCategories($this, "name\nFirst\n");
    $first = session('csv_import.categories');

    uploadCategories($this, "description\nbad\n");

    expect(session('csv_import.categories'))->toBe($first)->and(Storage::disk('local')->exists($first['path']))->toBeTrue();
});

test('a replacement upload deletes the file it replaces', function () {
    uploadCategories($this, "name\nFirst\n");
    $first = session('csv_import.categories');

    uploadCategories($this, "name\nSecond\n");
    $second = session('csv_import.categories');

    expect($second['token'])->not->toBe($first['token'])
        ->and(Storage::disk('local')->exists($first['path']))->toBeFalse()
        ->and(Storage::disk('local')->allFiles('csv-imports'))->toBe([$second['path']]);
});

test('a new upload deletes expired csv files and keeps unexpired files of other users and other files', function () {
    $disk = Storage::disk('local');
    $old = 'csv-imports/'.now()->subMinutes(61)->timestamp.'_11111111-1111-1111-1111-111111111111.csv';
    $young = 'csv-imports/'.now()->subMinutes(59)->timestamp.'_22222222-2222-2222-2222-222222222222.csv';
    $foreign = 'csv-imports/notes.txt';
    foreach ([$old, $young, $foreign] as $path) {
        $disk->put($path, 'x');
    }

    uploadCategories($this, "name\nA\n");

    expect($disk->exists($old))->toBeFalse()->and($disk->exists($young))->toBeTrue()->and($disk->exists($foreign))->toBeTrue()
        ->and($disk->allFiles('csv-imports'))->toHaveCount(3);
});

test('a public disk is refused as the import disk', function (string $disk, array $config) {
    config(['csv_import.disk' => $disk, ...$config]);
    $this->withoutExceptionHandling();

    expect(fn () => uploadCategories($this, "name\nA\n"))->toThrow(LogicException::class);
})->with([
    'the public disk' => ['public', []],
    'a disk with public visibility' => ['cloud', ['filesystems.disks.cloud' => ['driver' => 'local', 'root' => '/tmp/x', 'visibility' => 'public']]],
    'a disk that does not exist' => ['nowhere', []],
]);

test('a file the disk cannot write is reported, not recorded, and the earlier upload is kept', function (bool $throws) {
    Exceptions::fake();
    $real = Storage::disk('local');
    uploadCategories($this, 'name
First
');
    $first = session('csv_import.categories');

    // The disk now fails to write: put() returns false (or throws, if the disk is set to throw).
    $broken = Mockery::mock(Filesystem::class);
    $broken->shouldReceive('files')->andReturn([]);
    $throws ? $broken->shouldReceive('put')->once()->andThrow(new RuntimeException('disk is full')) : $broken->shouldReceive('put')->once()->andReturn(false);
    $broken->shouldNotReceive('delete');
    Storage::shouldReceive('disk')->with('local')->andReturn($broken);

    uploadCategories($this, 'name
Second
')->assertRedirect(route('categories.index'));

    expect(importError($this))->toBe('The file could not be uploaded. Please try again.')
        ->and(session('csv_import.categories'))->toBe($first)
        ->and($real->exists($first['path']))->toBeTrue();
    Exceptions::assertReported(RuntimeException::class);
})->with(['put returns false' => [false], 'put throws' => [true]]);

test('a failed write on a first upload records nothing', function () {
    Exceptions::fake();
    $broken = Mockery::mock(Filesystem::class);
    $broken->shouldReceive('files')->andReturn([]);
    $broken->shouldReceive('put')->once()->andReturn(false);
    Storage::shouldReceive('disk')->with('local')->andReturn($broken);

    uploadCategories($this, 'name
A
');

    expect(importError($this))->toBe('The file could not be uploaded. Please try again.')->and(session('csv_import.categories'))->toBeNull();
    Exceptions::assertReported(RuntimeException::class);
    Exceptions::assertReported(RuntimeException::class);
});
