<?php

use App\Enums\RecordStatus;
use App\Enums\RoleCode;
use App\Models\Branch;
use App\Models\User;
use Database\Factories\RoleFactory;

beforeEach(function () {
    [$this->admin, $this->organization, $this->main] = signedInAdministrator();
    $this->admin->update(['name' => 'Zed Admin', 'email' => 'zed.admin@example.test', 'username' => 'zedadmin']);
    $this->second = Branch::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Second Branch']);

    // The roles are seeded in every real environment; here all three must exist for the role filter.
    foreach (RoleCode::cases() as $code) {
        RoleFactory::findOrCreate($code);
    }
});

function filterUser(object $test, string $name, array $attributes = []): User
{
    return User::factory()->cashier()->create([
        'organization_id' => $test->organization->id,
        'branch_id' => $test->main->id,
        'name' => $name,
        'email' => strtolower(str_replace(' ', '.', $name)).'@example.test',
        'username' => strtolower(str_replace(' ', '', $name)),
        ...$attributes,
    ]);
}

/** @param array<string, mixed> $query */
function listedFor(object $test, array $query = []): array
{
    return listedUserNames($test->get(route('users.index', $query))->assertOk()->getContent());
}

test('search finds a user by name, email or username, ignoring case', function () {
    filterUser($this, 'Alice Wonder', ['email' => 'alice@pharma.test', 'username' => 'wonderland']);
    filterUser($this, 'Bob Builder', ['email' => 'bob@pharma.test', 'username' => 'builder1']);

    expect(listedFor($this, ['search' => 'ALICE']))->toBe(['Alice Wonder'])
        ->and(listedFor($this, ['search' => 'bob@pharma']))->toBe(['Bob Builder'])
        ->and(listedFor($this, ['search' => 'Wonderland']))->toBe(['Alice Wonder'])
        ->and(listedFor($this, ['search' => 'nobody']))->toBe([]);
});

test('percent and underscore in a search are literal', function () {
    filterUser($this, 'Percent 100%', ['email' => 'percent@example.test', 'username' => 'percent']);
    filterUser($this, 'Plain Person', ['email' => 'plain@example.test', 'username' => 'plain']);

    expect(listedFor($this, ['search' => '100%']))->toBe(['Percent 100%'])
        ->and(listedFor($this, ['search' => '%']))->toBe(['Percent 100%'])
        ->and(listedFor($this, ['search' => '_']))->toBe([]);
});

test('the role filter lists one role', function () {
    filterUser($this, 'Cash One');
    filterUser($this, 'Pharm One', ['role_id' => User::factory()->pharmacist()->make()->role_id]);

    expect(listedFor($this, ['role' => 'PHARMACIST']))->toBe(['Pharm One'])
        ->and(listedFor($this, ['role' => 'CASHIER']))->toBe(['Cash One'])
        ->and(listedFor($this, ['role' => 'ADMIN']))->toBe(['Zed Admin']);
});

test('the branch filter lists staff assigned to that branch and never an administrator', function () {
    filterUser($this, 'Main Staff');
    filterUser($this, 'Second Staff', ['branch_id' => $this->second->id]);

    expect($this->admin->branch_id)->toBe($this->main->id);
    expect(listedFor($this, ['branch' => $this->second->id]))->toBe(['Second Staff'])
        ->and(listedFor($this, ['branch' => $this->main->id]))->toBe(['Main Staff']);
});

test('the status filter lists active or inactive users', function () {
    filterUser($this, 'Live One');
    filterUser($this, 'Gone One', ['status' => RecordStatus::Inactive]);

    expect(listedFor($this, ['status' => 'Inactive']))->toBe(['Gone One'])
        ->and(listedFor($this, ['status' => 'Active']))->toBe(['Live One', 'Zed Admin']);
});

test('filters combine', function () {
    filterUser($this, 'Alice Main');
    filterUser($this, 'Alice Second', ['branch_id' => $this->second->id]);
    filterUser($this, 'Alice Gone', ['status' => RecordStatus::Inactive]);

    expect(listedFor($this, ['search' => 'alice', 'role' => 'CASHIER', 'branch' => $this->main->id, 'status' => 'Active']))->toBe(['Alice Main']);
});

test('a branch of another organization or an unknown value filters nothing', function () {
    filterUser($this, 'Someone');
    $foreign = Branch::factory()->create();

    expect(listedFor($this, ['branch' => $foreign->id]))->toBe(['Someone', 'Zed Admin'])
        ->and(listedFor($this, ['branch' => 'abc', 'role' => 'SUPERUSER', 'status' => 'Weird']))->toBe(['Someone', 'Zed Admin']);
});

test('odd query strings never cause a server error', function (array $query) {
    $this->get(route('users.index', $query))->assertOk();
})->with([
    'search array' => [['search' => ['a']]],
    'role array' => [['role' => ['ADMIN']]],
    'branch array' => [['branch' => ['1']]],
    'status array' => [['status' => ['Active']]],
    'huge branch' => [['branch' => '99999999999999999999999']],
    'negative page' => [['page' => '-3']],
    'text page' => [['page' => 'x']],
    'long search' => [['search' => str_repeat('a', 500)]],
]);

test('Reset Filters shows only while a filter really narrows the list', function (array $query, bool $shown) {
    $html = $this->get(route('users.index', $query))->getContent();

    expect(str_contains($html, 'Reset Filters'))->toBe($shown);
})->with([
    'no filter' => [[], false],
    'everything all' => [['role' => 'all', 'branch' => 'all', 'status' => 'all'], false],
    'unknown values' => [['role' => 'nope', 'branch' => '9999999', 'status' => 'nope', 'search' => '   '], false],
    'a page number only' => [['page' => 1], false],
    'search' => [['search' => 'a'], true],
    'role' => [['role' => 'CASHIER'], true],
    'status' => [['status' => 'Active'], true],
]);

test('Reset Filters shows for a real branch filter', function () {
    expect($this->get(route('users.index', ['branch' => $this->second->id]))->getContent())->toContain('Reset Filters');
});

test('the filter selects keep their chosen value and the pager keeps the filters', function () {
    foreach (range(1, 7) as $number) {
        filterUser($this, sprintf('Page Person %02d', $number), ['branch_id' => $this->second->id]);
    }
    $query = ['role' => 'CASHIER', 'branch' => $this->second->id, 'status' => 'Active', 'search' => 'page'];

    $html = $this->get(route('users.index', $query))->getContent();

    expect($html)->toContain('<option value="CASHIER" selected>Cashier</option>')
        ->toContain('<option value="'.$this->second->id.'" selected>Second Branch</option>')
        ->toContain('<option value="Active" selected>Active</option>')
        ->toContain('Showing 1–6 of 7 users')
        ->toContain('role=CASHIER')->toContain('search=page');
});

test('the empty state is shown when nothing matches', function () {
    $this->get(route('users.index', ['search' => 'zzzz']))
        ->assertSee('No users match the selected filters.')
        ->assertSee('Reset filters or add a staff account.');
});

test('the branch filter offers every branch of the organization and none of another', function () {
    Branch::factory()->create(['name' => 'Foreign Branch']);

    $this->get(route('users.index'))->assertSee('Second Branch')->assertDontSee('Foreign Branch');
});
