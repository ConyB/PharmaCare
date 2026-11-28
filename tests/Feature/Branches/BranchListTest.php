<?php

use App\Enums\RecordStatus;
use App\Models\Branch;
use Illuminate\Pagination\LengthAwarePaginator;

beforeEach(function () {
    [$this->admin, $this->organization, $this->main] = signedInAdministrator();
});

function makeBranch(object $test, array $attributes = []): Branch
{
    return Branch::factory()->create(['organization_id' => $test->organization->id, ...$attributes]);
}

/** @return list<string> the branch names in the order the page shows them */
function listedNames(string $html): array
{
    preg_match_all('/<span class="branch-name">(.*?)<\/span>/', $html, $matches);

    return array_map('html_entity_decode', $matches[1]);
}

test('the main branch is listed first, then the rest by name, five to a page', function () {
    foreach (['Zulu', 'Alpha', 'Mike', 'Bravo', 'Yankee'] as $name) {
        makeBranch($this, ['name' => $name]);
    }
    // Another organization's branches never show.
    Branch::factory()->create(['name' => 'Foreign']);

    $first = $this->get(route('branches.index'))->assertSee('Showing 1–5 of 6 branches')->getContent();
    expect(listedNames($first))->toBe(['Main Branch', 'Alpha', 'Bravo', 'Mike', 'Yankee'])
        ->and($first)->not->toContain('Foreign');

    expect(listedNames($this->get(route('branches.index', ['page' => 2]))->assertSee('Showing 6–6 of 6 branches')->getContent()))->toBe(['Zulu']);
});

test('search finds a branch by name, code, address or phone', function (string $field, string $value) {
    makeBranch($this, ['name' => 'Needle Branch', 'code' => 'NDL', 'address' => 'Needle Street 9', 'phone' => '0700 123456', $field => $value]);
    makeBranch($this, ['name' => 'Hay', 'code' => 'HAY', 'address' => 'Hay Road', 'phone' => '0711 999999']);

    expect(listedNames($this->get(route('branches.index', ['search' => $value]))->getContent()))->toBe([$field === 'name' ? $value : 'Needle Branch']);
})->with([
    'name' => ['name', 'Unique Name Zeta'],
    'code' => ['code', 'ZQX9'],
    'address' => ['address', 'Quarry Lane 77'],
    'phone' => ['phone', '+256 777 000111'],
]);

test('the status filter and pagination keep each other', function () {
    foreach (range(1, 6) as $number) {
        makeBranch($this, ['name' => 'Closed '.$number, 'status' => RecordStatus::Inactive]);
    }

    $html = $this->get(route('branches.index', ['status' => 'Inactive']))->assertSee('Showing 1–5 of 6 branches')->getContent();
    expect(listedNames($html))->not->toContain('Main Branch')
        ->and($html)->toContain('status=Inactive&amp;page=2')
        ->and($html)->toContain('Reset Filters');
});

test('percent and underscore in the search are matched literally', function () {
    makeBranch($this, ['name' => '100% Branch']);
    makeBranch($this, ['name' => 'Under_score']);
    makeBranch($this, ['name' => 'Plain']);

    expect(listedNames($this->get(route('branches.index', ['search' => '%']))->getContent()))->toBe(['100% Branch'])
        ->and(listedNames($this->get(route('branches.index', ['search' => '_']))->getContent()))->toBe(['Under_score']);
});

test('array query values do not cause a server error', function () {
    $this->get('/branches?search[]=a&status[]=Active&page[]=2')->assertOk()->assertDontSee('Reset Filters');
});

test('a page past the end goes to the last page', function () {
    $this->get(route('branches.index', ['page' => 9]))->assertRedirect(route('branches.index', ['page' => 1]));
});

test('the success toast survives the redirect when the only row on the last page is deactivated', function () {
    foreach (['Alpha', 'Bravo', 'Charlie', 'Delta', 'Zulu'] as $name) {
        makeBranch($this, ['name' => $name]);
    }
    $zulu = Branch::query()->where('name', 'Zulu')->firstOrFail();
    $page = route('branches.index', ['status' => 'Active', 'page' => 2]);
    expect(listedNames($this->get($page)->getContent()))->toBe(['Zulu']);

    // PATCH goes back to page 2, which is now past the end, so it redirects again to page 1.
    $this->from($page)->followingRedirects()->patch(route('branches.deactivate', $zulu))
        ->assertOk()
        ->assertSee('Branch deactivated successfully.');
    expect($zulu->fresh()->status)->toBe(RecordStatus::Inactive);
});

test('the no-match and no-branches empty states differ', function () {
    $this->get(route('branches.index', ['search' => 'zzz-nothing']))
        ->assertSee('No branches match the selected filters.')->assertDontSee('No branches have been added yet.');

    // No branch at all cannot happen on the real screen (the main branch cannot be deactivated or deleted),
    // so the markup is checked by rendering the view with an empty list.
    $this->view('administration.branches.index', [
        'branches' => new LengthAwarePaginator([], 0, 5),
        'hasAnyBranch' => false,
        'failedBranch' => null,
    ])->assertSee('No branches have been added yet.')->assertSee('Add the first pharmacy location to begin.');
});

test('a row shows its contact, type, status and the Details data with every assigned user counted', function () {
    $branch = makeBranch($this, ['name' => 'Detail Branch', 'phone' => '0700 111222', 'email' => 'd@x.test', 'address' => 'Somewhere']);
    userWithRole('cashier', $this->organization, $branch);
    userWithRole('cashier', $this->organization, $branch, ['status' => RecordStatus::Inactive]);

    $html = $this->get(route('branches.index'))->getContent();

    expect($html)->toContain('0700 111222')->toContain('d@x.test')
        ->and($html)->toContain('&quot;assigned_users&quot;:2')
        ->and($html)->toContain('data-blocked-message="Reassign active staff before deactivating this branch."')
        ->and($html)->toContain('data-blocked-message="Assign another active branch as the Main Branch before deactivating this branch."');
});

test('nothing on the page can delete a branch', function () {
    expect($this->get(route('branches.index'))->getContent())->not->toMatch('/method="DELETE"|_method" value="DELETE"/i');
});
