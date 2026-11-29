<?php

use App\Enums\RecordStatus;
use App\Models\MedicineCategory;
use App\Models\User;
use App\Services\CsvImport\CategoryCsvImport;
use App\Services\CsvImport\CsvImportException;
use App\Services\CsvImport\CsvImportModule;
use App\Services\CsvImport\CsvImportService;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Tests\Support\FailingCategoryCsvImport;

beforeEach(function () {
    Storage::fake('local');
    [$this->admin, $this->organization] = signedInAdministrator();
    $this->service = app(CsvImportService::class);
});

/** Uploads through the service (no HTTP) so the session records it. */
function storeCsv(object $test, CsvImportModule $module, string $content, ?User $user = null): void
{
    $test->service->store($module, $user ?? $test->admin, csvUpload($content));
}

test('a preview saves nothing', function () {
    $module = app(CategoryCsvImport::class);
    storeCsv($this, $module, "name\nOne\nTwo\nThree\n");

    $preview = $this->service->preview($module, $this->admin);

    expect($preview->validCount())->toBe(3)
        ->and(MedicineCategory::count())->toBe(0)
        ->and(DB::table('medicine_categories')->count())->toBe(0)
        ->and(Storage::disk('local')->allFiles('csv-imports'))->toHaveCount(1)
        ->and(session('csv_import.categories.token'))->toBe($preview->token);
});

test('a preview finds duplicates inside the file exactly as the unique index does, and still saves nothing', function () {
    $module = app(CategoryCsvImport::class);
    storeCsv($this, $module, "name\nÉclair\neclair\nECLAIR  \nStraße\nStrasse\n");

    $preview = $this->service->preview($module, $this->admin);

    $errors = array_column($preview->rows, 'error');
    expect($errors[0])->toBeNull()
        ->and($errors[1])->toBe('A category with this name already exists.')
        ->and($errors[2])->toBe('A category with this name already exists.')
        ->and(MedicineCategory::count())->toBe(0);

    // The preview and the real insert agree: the same names collide on the unique index itself.
    foreach ([['Éclair', 'eclair', true], ['Éclair', 'Eclair', true], ['Apple', 'Pear', false]] as [$first, $second, $collides]) {
        DB::beginTransaction();
        MedicineCategory::addTo($this->organization->id, $first, null, RecordStatus::Active);
        $threw = false;
        try {
            MedicineCategory::addTo($this->organization->id, $second, null, RecordStatus::Active);
        } catch (UniqueConstraintViolationException) {
            $threw = true;
        }
        DB::rollBack();
        expect($threw)->toBe($collides);
    }
});

test('a preview that fails half way rolls everything back and the error is not swallowed', function () {
    $module = new FailingCategoryCsvImport;
    FailingCategoryCsvImport::$failOnCall = 3;
    storeCsv($this, $module, "name\nA\nB\nC\nD\n");
    $levelBefore = DB::transactionLevel();

    expect(fn () => $this->service->preview($module, $this->admin))->toThrow(RuntimeException::class, 'simulated failure at row 3');

    expect(MedicineCategory::count())->toBe(0)->and(DB::transactionLevel())->toBe($levelBefore);
});

test('a database error other than a duplicate is not turned into an invalid row', function () {
    $module = new class extends CategoryCsvImport
    {
        public function createRecord(array $values, User $user): void
        {
            throw new QueryException('mysql', 'insert into x', [], new PDOException('Deadlock found when trying to get lock'));
        }
    };
    storeCsv($this, $module, "name\nA\n");

    expect(fn () => $this->service->preview($module, $this->admin))->toThrow(QueryException::class);
    expect(MedicineCategory::count())->toBe(0);
});

test('the page shows a plain message, not an error page, when a preview cannot be prepared', function () {
    $module = new FailingCategoryCsvImport;
    FailingCategoryCsvImport::$failOnCall = 1;
    storeCsv($this, $module, "name\nA\n");
    session()->flash('csv_import_open', ['categories' => 'preview']);

    $state = $this->service->pageState($module, $this->admin);

    expect($state['open'])->toBeTrue()->and($state['preview'])->toBeNull()
        ->and($state['error'])->toBe('The preview could not be prepared. Please upload the file again.')
        ->and(MedicineCategory::count())->toBe(0);
});

test('a preview refuses an upload that belongs to someone else', function () {
    $module = app(CategoryCsvImport::class);
    storeCsv($this, $module, "name\nA\n");
    $other = userWithRole('admin', $this->organization, null);

    expect(fn () => $this->service->preview($module, $other))->toThrow(CsvImportException::class);
});

/**
 * Medicines (L5) now do this for real (MedicineCsvImport); this stand-in keeps the shared mechanism covered on its own: a name that must
 * resolve to an ACTIVE category of the user's organization (never creating one), a status the role may
 * not choose, and a column the role may not set. This stand-in module writes categories only to prove it.
 */
test('a module can resolve a lookup, force a status by role and ignore a column by role', function () {
    $module = new class implements CsvImportModule
    {
        public function slug(): string
        {
            return 'categories';
        }

        public function title(): string
        {
            return 'Things';
        }

        public function singular(): string
        {
            return 'thing';
        }

        public function columns(): array
        {
            return ['name' => true, 'category_name' => true, 'notes' => false, 'status' => false];
        }

        public function previewColumns(): array
        {
            return ['name', 'category_name'];
        }

        public function helpText(): string
        {
            return '';
        }

        public function indexRoute(): string
        {
            return 'categories.index';
        }

        public function authorize(User $user): bool
        {
            return true;
        }

        public function validateRow(array $cells, User $user): array
        {
            // Contract point 6: category_name must be an Active category of the user's organization.
            $category = MedicineCategory::forOrganization($user->organization_id)->where('name', $cells['category_name'])->where('status', RecordStatus::Active)->first();
            $validator = Validator::make(['name' => $cells['name']], ['name' => ['required']], ['name.required' => 'Name is required.']);

            if (! $category) {
                return ['values' => [], 'error' => 'Choose an active medicine category.'];
            }
            if ($validator->fails()) {
                return ['values' => [], 'error' => $validator->errors()->first()];
            }

            return ['values' => [
                'name' => $cells['name'],
                // Contract point 7: a Pharmacist's rows are always Active; only an Administrator may choose.
                'status' => $user->isAdministrator() && $cells['status'] === 'Inactive' ? 'Inactive' : 'Active',
                'notes' => $user->isAdministrator() ? $cells['notes'] : null,
            ], 'error' => null];
        }

        public function createRecord(array $values, User $user): void
        {
            MedicineCategory::addTo($user->organization_id, $values['name'], $values['notes'], RecordStatus::from($values['status']));
        }

        public function duplicateMessage(): string
        {
            return 'Duplicate.';
        }
    };

    MedicineCategory::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Tablets']);
    MedicineCategory::factory()->inactive()->create(['organization_id' => $this->organization->id, 'name' => 'Retired']);
    MedicineCategory::factory()->create(['name' => 'Tablets Elsewhere']);
    $csv = "name,category_name,notes,status\nAspirin,Tablets,a note,Inactive\nOld,Retired,,\nUnknown,Nowhere,,\nForeign,Tablets Elsewhere,,\n";

    $pharmacist = userWithRole('pharmacist', $this->organization, $this->admin->branch);
    storeCsv($this, $module, $csv, $pharmacist);

    $result = $this->service->confirm($module, $pharmacist, session('csv_import.categories.token'));

    expect(array_column($result->rows, 'error'))->toBe([null, 'Choose an active medicine category.', 'Choose an active medicine category.', 'Choose an active medicine category.']);
    $aspirin = MedicineCategory::where('name', 'Aspirin')->sole();
    expect($aspirin->status)->toBe(RecordStatus::Active)->and($aspirin->description)->toBeNull()->and($aspirin->organization_id)->toBe($this->organization->id)
        ->and(MedicineCategory::where('name', 'Old')->exists())->toBeFalse()
        ->and(MedicineCategory::where('name', 'Tablets')->count())->toBe(1);
});
