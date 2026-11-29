<?php

use App\Enums\RecordStatus;
use App\Models\MedicineCategory;
use App\Models\Organization;
use App\Services\CsvImport\CategoryCsvImport;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FailingCategoryCsvImport;

beforeEach(function () {
    Storage::fake('local');
    [$this->admin, $this->organization] = signedInAdministrator();
});

function uploadAndGetToken(object $test, string $content): string
{
    $test->post(route('imports.upload', 'categories'), ['file' => csvUpload($content)])->assertRedirect(route('categories.index'));

    return session('csv_import.categories.token');
}

function confirmImport(object $test, ?string $token, array $extra = [])
{
    return $test->post(route('imports.confirm', 'categories'), ['token' => $token, ...$extra]);
}

/** The inline message the modal shows after a refused confirm. */
function modalMessage(object $test): string
{
    $html = $test->get(route('categories.index'))->getContent();
    preg_match('/<div class="alert alert-danger py-2 mb-3" role="alert">(.*?)<\/div>/s', $html, $match);

    return html_entity_decode($match[1] ?? '');
}

test('confirm saves the valid rows for the signed-in organization, skips the invalid ones and reports both', function () {
    $token = uploadAndGetToken($this, "name,description,status\nAntacids,For heartburn,\nBalms,,inactive\n,,\n,no name,\nCough,,Pending\n");

    confirmImport($this, $token)
        ->assertRedirect(route('categories.index'))
        ->assertSessionHas('toast', ['type' => 'success', 'message' => '2 categories imported; 2 invalid rows skipped.']);

    $saved = MedicineCategory::orderBy('name')->get();
    expect($saved->pluck('name')->all())->toBe(['Antacids', 'Balms'])
        ->and($saved->pluck('status')->all())->toBe([RecordStatus::Active, RecordStatus::Inactive])
        ->and($saved->first()->description)->toBe('For heartburn')
        ->and($saved->pluck('organization_id')->unique()->all())->toBe([$this->organization->id]);
});

test('one imported row says "1 category imported"', function () {
    $token = uploadAndGetToken($this, "name\nOnly\n");

    confirmImport($this, $token)->assertSessionHas('toast', ['type' => 'success', 'message' => '1 category imported; 0 invalid rows skipped.']);
});

test('the file is deleted and the upload forgotten after a confirm', function () {
    $token = uploadAndGetToken($this, "name\nA\n");

    confirmImport($this, $token);

    expect(Storage::disk('local')->allFiles())->toBe([])->and(session('csv_import.categories'))->toBeNull();
});

test('a duplicate inside the file and against saved records, in any case or accent, is skipped by the database rule', function () {
    MedicineCategory::factory()->inactive()->create(['organization_id' => $this->organization->id, 'name' => 'Existing']);
    $token = uploadAndGetToken($this, "name\nCafé\ncafe\nCAFE \nexisting\nEXISTING\nFresh\n");

    $this->get(route('categories.index'))->assertSee('6 total · 2 valid · 4 invalid');

    confirmImport($this, $token)->assertSessionHas('toast', ['type' => 'success', 'message' => '2 categories imported; 4 invalid rows skipped.']);

    expect(MedicineCategory::forOrganization($this->organization)->orderBy('name')->pluck('name')->all())->toBe(['Café', 'Existing', 'Fresh']);
});

test('a name another organization uses is not a duplicate', function () {
    MedicineCategory::factory()->create(['name' => 'Shared Name']);
    $token = uploadAndGetToken($this, "name\nShared Name\n");

    confirmImport($this, $token)->assertSessionHas('toast', ['type' => 'success', 'message' => '1 category imported; 0 invalid rows skipped.']);
});

test('a category added between the preview and the confirm makes that row invalid', function () {
    $token = uploadAndGetToken($this, "name\nLate Arrival\nOther\n");
    MedicineCategory::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Late Arrival']);

    confirmImport($this, $token)->assertSessionHas('toast', ['type' => 'success', 'message' => '1 category imported; 1 invalid row skipped.']);

    expect(MedicineCategory::count())->toBe(2);
});

test('a row whose insert hits the unique index at the last moment is skipped and never fails the import', function () {
    $token = uploadAndGetToken($this, "name\nFirst\nRacing\nLast\n");
    $organizationId = $this->organization->id;
    MedicineCategory::creating(function (MedicineCategory $category) use ($organizationId): void {
        // Another request commits "Racing" just before our insert, after our own check passed.
        if ($category->name === 'Racing') {
            DB::table('medicine_categories')->insert(['organization_id' => $organizationId, 'name' => 'Racing', 'status' => 'Active', 'created_at' => now(), 'updated_at' => now()]);
        }
    });

    confirmImport($this, $token)->assertSessionHas('toast', ['type' => 'success', 'message' => '2 categories imported; 1 invalid row skipped.']);

    expect(MedicineCategory::orderBy('name')->pluck('name')->all())->toBe(['First', 'Last', 'Racing']);
});

test('confirm with no valid row is refused, saves nothing and keeps the file', function () {
    MedicineCategory::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Taken']);
    $token = uploadAndGetToken($this, "name\nTaken\n");

    confirmImport($this, $token)->assertRedirect(route('categories.index'));

    // (Session assertions come after the page is read: they would age the flashed data first.)
    expect(modalMessage($this))->toBe('There are no valid rows to import.')
        ->and(MedicineCategory::count())->toBe(1)
        ->and(Storage::disk('local')->allFiles('csv-imports'))->toHaveCount(1);
});

test('the browser can not supply rows, paths or the organization', function () {
    $token = uploadAndGetToken($this, "name\nFrom The File\n");
    $other = Organization::factory()->create();

    confirmImport($this, $token, [
        'rows' => [['name' => 'Injected']], 'path' => 'csv-imports/other.csv', 'organization_id' => $other->id, 'name' => 'Injected too',
    ])->assertSessionHas('toast');

    $category = MedicineCategory::sole();
    expect($category->name)->toBe('From The File')->and($category->organization_id)->toBe($this->organization->id);
});

test('confirm re-reads and re-checks the stored file, it does not trust the earlier preview', function () {
    $token = uploadAndGetToken($this, "name\nPreviewed\n");
    Storage::disk('local')->put(session('csv_import.categories.path'), "name\nChanged On Disk\n,\nPreviewed\n");

    confirmImport($this, $token);

    expect(MedicineCategory::orderBy('name')->pluck('name')->all())->toBe(['Changed On Disk', 'Previewed']);
});

test('a file that became invalid after the upload is refused with its message and nothing is saved', function () {
    $token = uploadAndGetToken($this, "name\nA\n");
    Storage::disk('local')->put(session('csv_import.categories.path'), "name\n\"unclosed\n");

    confirmImport($this, $token)->assertRedirect();

    expect(MedicineCategory::count())->toBe(0);
});

test('a repeated confirm says the file was already imported and imports nothing twice', function () {
    $token = uploadAndGetToken($this, "name\nA\nB\n");

    confirmImport($this, $token)->assertSessionHas('toast.type', 'success');
    confirmImport($this, $token)->assertSessionHas('toast', ['type' => 'info', 'message' => 'This file has already been imported.']);

    expect(MedicineCategory::count())->toBe(2);
});

test('a confirm while another confirm of the same file is running is refused', function () {
    $token = uploadAndGetToken($this, "name\nA\n");
    $lock = Cache::lock('csv-import:'.$token, 60);
    expect($lock->get())->toBeTrue();

    confirmImport($this, $token)->assertSessionHas('toast', ['type' => 'info', 'message' => 'This import is already being processed.']);

    expect(MedicineCategory::count())->toBe(0);
    $lock->release();
});

test('another user can not confirm someone elses upload', function (string $field) {
    $token = uploadAndGetToken($this, "name\nA\n");
    $record = session('csv_import.categories');
    $otherAdmin = userWithRole('admin', Organization::factory()->create(), null);
    // The recorded upload belongs to someone else (as if the session had been copied).
    session()->put('csv_import.categories', match ($field) {
        'user_id' => [...$record, 'user_id' => $otherAdmin->id],
        'organization_id' => [...$record, 'organization_id' => $otherAdmin->organization_id],
        'module' => [...$record, 'module' => 'medicines'],
    });

    confirmImport($this, $token)->assertSessionHas('toast.type', 'warning');

    expect(MedicineCategory::count())->toBe(0);
})->with(['user_id', 'organization_id', 'module']);

test('an upload older than 60 minutes is rejected and its file deleted; 59 minutes is fine', function () {
    $token = uploadAndGetToken($this, "name\nOld\n");
    $path = session('csv_import.categories.path');

    $this->travel(61)->minutes();
    confirmImport($this, $token)->assertSessionHas('toast', ['type' => 'warning', 'message' => 'This upload has expired. Upload the file again.']);

    expect(MedicineCategory::count())->toBe(0)->and(Storage::disk('local')->exists($path))->toBeFalse();

    $this->travelBack();
    $fresh = uploadAndGetToken($this, "name\nFresh\n");
    $this->travel(59)->minutes();
    confirmImport($this, $fresh)->assertSessionHas('toast.type', 'success');
});

test('a missing file is reported as expired', function () {
    $token = uploadAndGetToken($this, "name\nA\n");
    Storage::disk('local')->delete(session('csv_import.categories.path'));

    confirmImport($this, $token)->assertSessionHas('toast', ['type' => 'warning', 'message' => 'This upload has expired. Upload the file again.']);
});

test('confirming with no upload at all is refused', function () {
    confirmImport($this, 'nothing')->assertSessionHas('toast.type', 'warning');
    confirmImport($this, null)->assertSessionHas('toast.type', 'warning');

    expect(MedicineCategory::count())->toBe(0);
});

test('an older preview can not import a newer file uploaded since, for example in a second tab', function () {
    $older = uploadAndGetToken($this, "name\nFrom The Older File\n");
    $newer = uploadAndGetToken($this, "name\nFrom The Newer File\n");

    confirmImport($this, $older)
        ->assertRedirect(route('categories.index'))
        ->assertSessionHas('toast.type', 'warning')
        ->assertSessionHas('csv_import_open', ['categories' => 'preview']);

    expect(MedicineCategory::count())->toBe(0)->and(session('csv_import.categories.token'))->toBe($newer);

    // The modal reopens on the newest file's preview, which can then be confirmed.
    $this->get(route('categories.index'))->assertSee('From The Newer File');
    confirmImport($this, $newer)->assertSessionHas('toast.type', 'success');
    expect(MedicineCategory::sole()->name)->toBe('From The Newer File');
});

test('a confirm that fails half way saves nothing, keeps the file and shows a plain message', function () {
    config(['csv_import.modules.categories' => FailingCategoryCsvImport::class]);
    FailingCategoryCsvImport::$failOnCall = 3;
    $token = uploadAndGetToken($this, "name\nA\nB\nC\nD\n");

    confirmImport($this, $token)->assertRedirect(route('categories.index'));

    $message = modalMessage($this);
    expect(MedicineCategory::count())->toBe(0)
        ->and($message)->toBe('The import could not be completed. Nothing was saved. Please try again.')
        ->and($message)->not->toContain('simulated')->not->toContain('SQL')
        ->and(Storage::disk('local')->allFiles('csv-imports'))->toHaveCount(1)
        ->and(session('csv_import.categories.token'))->toBe($token);

    // The file was kept, so a retry works.
    config(['csv_import.modules.categories' => CategoryCsvImport::class]);
    confirmImport($this, $token)->assertSessionHas('toast', ['type' => 'success', 'message' => '4 categories imported; 0 invalid rows skipped.']);
});
