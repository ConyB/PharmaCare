<?php

use App\Enums\RecordStatus;
use App\Enums\RoleCode;
use App\Models\Branch;
use App\Models\User;
use Database\Factories\RoleFactory;

beforeEach(function () {
    [$this->admin, $this->organization, $this->main] = signedInAdministrator();
    foreach (RoleCode::cases() as $code) {
        RoleFactory::findOrCreate($code);
    }
});

test('the page has the Add User button and both modals with the prototype fields in order', function () {
    $html = $this->get(route('users.index'))->getContent();

    expect($html)->toContain('data-modal-open="user-add"')->toContain('Add User')
        ->toContain('id="user-add"')->toContain('id="user-edit"')
        ->toContain('action="'.route('users.store').'"');

    preg_match('/class="modal fade" id="user-add".*?<\/form>/s', $html, $add);
    preg_match_all('/name="(name|email|phone|username|role|branch_id|status|password)"/', $add[0], $names);

    expect($names[1])->toBe(['name', 'email', 'phone', 'username', 'role', 'branch_id', 'status', 'password']);
    expect($add[0])->toContain('Full name')->toContain('Assigned Branch')->toContain('Initial password')
        ->toContain('Only active branches can be assigned to staff.');
});

test('Cashier is selected by default on Add and the roles are the three approved ones', function () {
    $html = $this->get(route('users.index'))->getContent();
    preg_match('/class="modal fade" id="user-add".*?<\/form>/s', $html, $add);

    expect($add[0])->toContain('<option value="CASHIER" selected>Cashier</option>')
        ->toContain('<option value="ADMIN" >Administrator</option>')->toContain('<option value="PHARMACIST" >Pharmacist</option>');
});

test('only active branches of this organization are offered for assignment', function () {
    Branch::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Open Branch']);
    Branch::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Shut Branch', 'status' => RecordStatus::Inactive]);
    Branch::factory()->create(['name' => 'Foreign Branch']);

    $html = $this->get(route('users.index'))->getContent();
    preg_match('/class="modal fade" id="user-add".*?<\/form>/s', $html, $add);

    expect($add[0])->toContain('Select active branch')->toContain('Open Branch')->toContain('Main Branch')
        ->not->toContain('Shut Branch')->not->toContain('Foreign Branch');
});

test('the status is an editable Active or Inactive select on Add and a disabled one on Edit', function () {
    $html = $this->get(route('users.index'))->getContent();
    preg_match('/class="modal fade" id="user-add".*?<\/form>/s', $html, $add);
    preg_match('/class="modal fade" id="user-edit".*?<\/form>/s', $html, $edit);

    expect($add[0])->toMatch('/<select[^>]*name="status"(?![^>]*disabled)/')->toContain('<option value="Active" selected>Active</option>')
        ->and($edit[0])->toMatch('/<select[^>]*name="status"[^>]*disabled[^>]*data-display-only/')
        ->and($edit[0])->toContain('Use the Activate/Deactivate action to change account status safely.');
});

test('the edit button carries the row values, and an inactive branch is not offered as the current one', function () {
    $shut = Branch::factory()->create(['organization_id' => $this->organization->id, 'status' => RecordStatus::Inactive]);
    $ok = User::factory()->pharmacist()->create(['organization_id' => $this->organization->id, 'branch_id' => $this->main->id, 'name' => 'Ok Person']);
    $stranded = User::factory()->cashier()->create(['organization_id' => $this->organization->id, 'branch_id' => $shut->id, 'name' => 'Stranded Person', 'status' => RecordStatus::Inactive]);

    $html = $this->get(route('users.index'))->getContent();
    $values = function (string $name) use ($html): array {
        preg_match('/data-values="([^"]*)"[^>]*title="Edit '.$name.'"/', $html, $match);

        return json_decode(html_entity_decode($match[1]), true);
    };

    expect($values('Ok Person'))->toMatchArray(['role' => 'PHARMACIST', 'branch_id' => $this->main->id, 'status' => 'Active'])
        ->and($values('Stranded Person'))->toMatchArray(['role' => 'CASHIER', 'branch_id' => null, 'status' => 'Inactive'])
        ->and($values('Ok Person'))->not->toHaveKey('password')
        ->and($html)->toContain('data-action="'.route('users.update', $ok).'"')->toContain('data-action="'.route('users.update', $stranded).'"');
});

test('a failed Add reopens the add modal with the typed values and the error under the field', function () {
    $this->from(route('users.index'))->post(route('users.store'), userPayload(['email' => 'bad', 'name' => 'Typed Name', 'password' => 'abc']))
        ->assertRedirect(route('users.index'));

    $html = $this->get(route('users.index'))->getContent();

    expect($html)->toMatch('/id="user-add"[^>]*data-reopen/')
        ->and($html)->toContain('value="Typed Name"')->toContain('value="bad"')
        ->and($html)->toContain('Enter a valid email address.')->toContain('Initial password must contain at least 8 characters.')
        ->and($html)->toContain('Please correct the highlighted fields.')
        ->and($html)->not->toContain('value="abc"');
});

test('a failed Edit reopens the edit modal for that record with its update address', function () {
    $user = User::factory()->cashier()->create(['organization_id' => $this->organization->id, 'branch_id' => $this->main->id]);

    $this->from(route('users.index'))->put(route('users.update', $user), userPayload(['_modal' => 'user-edit', '_record' => $user->id, 'email' => 'bad']))
        ->assertRedirect(route('users.index'));

    $html = $this->get(route('users.index'))->getContent();

    expect($html)->toMatch('/id="user-edit"[^>]*data-reopen/')
        ->and($html)->toContain('data-failed-record="'.$user->id.'"')
        ->and($html)->toContain('action="'.route('users.update', $user).'"');
});

test('a page with no failed form reopens nothing', function () {
    $this->get(route('users.index'))->assertDontSee('data-reopen', false);
});

test('the details modal has its fields and an Edit User button', function () {
    $html = $this->get(route('users.index'))->getContent();

    expect($html)->toContain('data-user-detail-edit')->toContain('Edit User');
});

test('an array sent as old input does not crash the form', function () {
    $this->from(route('users.index'))->post(route('users.store'), userPayload(['name' => ['x'], 'role' => ['y'], 'branch_id' => ['z'], 'status' => ['q']]));

    $this->get(route('users.index'))->assertOk();
});
