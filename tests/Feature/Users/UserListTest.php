<?php

use App\Enums\RecordStatus;
use App\Models\Branch;
use App\Models\User;

beforeEach(function () {
    [$this->admin, $this->organization, $this->main] = signedInAdministrator();
    // The signed-in Administrator is on every list, so give them a name that sorts last and is easy to skip.
    $this->admin->update(['name' => 'Zed Admin', 'email' => 'zed.admin@example.test', 'username' => 'zedadmin']);
});

function makeStaffUser(object $test, array $attributes = []): User
{
    return User::factory()->cashier()->create([
        'organization_id' => $test->organization->id,
        'branch_id' => $test->main->id,
        ...$attributes,
    ]);
}

/** @return list<string> the user names in the order the page shows them */
function listedUserNames(string $html): array
{
    preg_match_all('/<strong class="user-name">(.*?)<\/strong>/', $html, $matches);

    return array_map('html_entity_decode', $matches[1]);
}

test('users are listed by name, six to a page', function () {
    foreach (range(1, 7) as $number) {
        makeStaffUser($this, ['name' => sprintf('Person %02d', 8 - $number)]);
    }

    $first = $this->get(route('users.index'))->assertSee('Showing 1–6 of 8 users')->getContent();
    expect(listedUserNames($first))->toBe(['Person 01', 'Person 02', 'Person 03', 'Person 04', 'Person 05', 'Person 06']);

    expect(listedUserNames($this->get(route('users.index', ['page' => 2]))->assertSee('Showing 7–8 of 8 users')->getContent()))->toBe(['Person 07', 'Zed Admin']);
});

test('a page past the end goes to the last real page', function () {
    $this->get(route('users.index', ['page' => 9]))->assertRedirect(route('users.index', ['page' => 1]));
});

test('each row shows the prototype columns, the username line and the branch text', function () {
    makeStaffUser($this, ['name' => 'Full Person', 'email' => 'full@example.test', 'username' => 'fullp', 'phone' => '+256 700 000000']);
    makeStaffUser($this, ['name' => 'Bare Person', 'email' => 'bare@example.test', 'username' => null, 'phone' => null, 'branch_id' => null]);

    $html = $this->get(route('users.index'))->getContent();

    expect($html)->toContain('<th>User</th><th>Role</th><th>Branch</th><th>Phone</th><th>Status</th><th class="table-actions">Actions</th>')
        ->toContain('<strong class="user-name">Full Person</strong><small>full@example.test · @fullp</small>')
        ->toContain('<strong class="user-name">Bare Person</strong><small>bare@example.test</small>')
        ->toContain('<td>+256 700 000000</td>')
        ->toContain('<td>—</td>')
        ->toContain('<td>Main Branch</td>')
        ->toContain('<td>Assignment required</td>')
        ->toContain('<td>Organization-wide</td>')
        ->toContain('<span class="badge-status info">Cashier</span>')
        ->toContain('<span class="badge-status info">Administrator</span>')
        ->toContain('<span class="badge-status success">Active</span>');
});

test('an administrator with a stored branch still shows as organization-wide', function () {
    expect($this->admin->branch_id)->not->toBeNull();

    $this->get(route('users.index'))->assertSee('<td>Organization-wide</td>', false)->assertDontSee('<td>Main Branch</td>', false);
});

test('names and other typed values are escaped', function () {
    makeStaffUser($this, ['name' => '<script>alert(1)</script>', 'email' => 'x@example.test']);

    $html = $this->get(route('users.index'))->getContent();

    expect($html)->not->toContain('<script>alert(1)</script>')->toContain('&lt;script&gt;alert(1)&lt;/script&gt;');
});

test('the details data of a row holds the real values and no password', function () {
    $user = makeStaffUser($this, ['name' => 'Detail Person', 'email' => 'detail@example.test', 'username' => 'detailp', 'phone' => '0700 123 456']);

    $html = $this->get(route('users.index'))->getContent();
    preg_match('/data-user-details="([^"]*)"[^>]*aria-label="View Detail Person"/', $html, $match);
    $details = json_decode(html_entity_decode($match[1]), true);

    expect($details)->toMatchArray([
        'id' => $user->id, 'name' => 'Detail Person', 'email' => 'detail@example.test', 'username' => 'detailp',
        'phone' => '0700 123 456', 'role' => 'Cashier', 'branch' => 'Main Branch', 'status' => 'Active',
        'created' => $user->created_at->format('d M Y'),
    ])->and(array_keys($details))->not->toContain('password', 'remember_token');
    expect($html)->toContain('id="user-details"')->toContain('Branch Assignment')->toContain('Last Updated');
});

test('an inactive user shows an inactive badge', function () {
    makeStaffUser($this, ['name' => 'Gone Person', 'status' => RecordStatus::Inactive]);

    $this->get(route('users.index'))->assertSee('<span class="badge-status neutral">Inactive</span>', false);
});

test('a staff user on an inactive branch still shows the branch name', function () {
    $branch = Branch::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Closed Branch', 'status' => RecordStatus::Inactive]);
    makeStaffUser($this, ['name' => 'Stranded', 'branch_id' => $branch->id, 'status' => RecordStatus::Inactive]);

    $this->get(route('users.index'))->assertSee('<td>Closed Branch</td>', false);
});
