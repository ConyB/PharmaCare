<?php

use App\Enums\RecordStatus;
use App\Models\Branch;

beforeEach(function () {
    [$this->admin, $this->organization, $this->main] = signedInAdministrator();
    $this->second = Branch::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Second']);
});

function failedSubmit(object $test, string $modal, ?Branch $record, array $overrides = []): string
{
    $body = ['_modal' => $modal, ...branchPayload(['name' => '']), ...$overrides];

    if ($record) {
        $body['_record'] = $record->id;
        $test->from(route('branches.index'))->put(route('branches.update', $record), $body)->assertRedirect(route('branches.index'));
    } else {
        $test->from(route('branches.index'))->post(route('branches.store'), $body)->assertRedirect(route('branches.index'));
    }

    return $test->get(route('branches.index'))->assertOk()->getContent();
}

/** The opening tag of the field with this id. */
function fieldTag(string $html, string $id): string
{
    preg_match('/<(?:input|select)[^>]*id="'.preg_quote($id, '/').'"[^>]*>/', $html, $match);

    return $match[0] ?? '';
}

test('a page with no failed form reopens nothing', function () {
    $html = $this->get(route('branches.index'))->getContent();

    expect($html)->not->toContain('data-reopen')->not->toContain('is-invalid');
});

test('a failed add reopens the add modal with its error, old input and the ticked main box', function () {
    $html = failedSubmit($this, 'branch-add', null, ['phone' => '0700 555666', 'is_main' => '1']);

    expect($html)->toMatch('/id="branch-add"[^>]*data-reopen/')
        ->and($html)->not->toMatch('/id="branch-edit"[^>]*data-reopen/')
        ->and($html)->toContain('Branch name is required.')
        ->and($html)->toContain('value="0700 555666"')
        ->and(fieldTag($html, 'branch-add-is_main'))->toContain('checked')->not->toContain('disabled')
        ->and(fieldTag($html, 'branch-add-status'))->toContain('disabled');
    expect(Branch::query()->count())->toBe(2);
});

test('a failed add with the box unticked reopens unticked', function () {
    $html = failedSubmit($this, 'branch-add', null);

    expect(fieldTag($html, 'branch-add-is_main'))->not->toContain('checked');
});

test('a failed edit of another branch reopens the edit modal for that record and keeps the ticked box', function () {
    $html = failedSubmit($this, 'branch-edit', $this->second, ['is_main' => '1']);

    expect($html)->toMatch('/id="branch-edit"[^>]*data-reopen/')
        ->and($html)->toContain('data-failed-record="'.$this->second->id.'"')
        ->and($html)->toContain(route('branches.update', $this->second))
        ->and(fieldTag($html, 'branch-edit-is_main'))->toContain('checked')->not->toContain('disabled')
        ->and($html)->toContain('Choosing this transfers the designation');
});

test('a failed edit of the main branch reopens with the box ticked and locked, whatever was submitted', function () {
    $html = failedSubmit($this, 'branch-edit', $this->main);

    expect(fieldTag($html, 'branch-edit-is_main'))->toContain('checked')->toContain('disabled')
        ->and($html)->toMatch('/<small data-help-locked >/')
        ->and($html)->toMatch('/<small data-help-unlocked hidden>/');
});

test('a failed edit shows the records real status, not a submitted one', function () {
    $this->second->forceFill(['status' => RecordStatus::Inactive])->save();

    $html = failedSubmit($this, 'branch-edit', $this->second, ['status' => 'Active']);

    expect($html)->toMatch('/id="branch-edit-status".*?<option value="Active" >Active<\/option>\s*<option value="Inactive" selected>/s');
});

test('a refused rule reopens the same modal with the message under the status field', function () {
    $html = failedSubmit($this, 'branch-edit', $this->main, ['name' => 'Main Branch', 'is_main' => '0']);

    expect($html)->toMatch('/id="branch-edit"[^>]*data-reopen/')
        ->and($html)->toContain('Designate another active branch as Main instead of unsetting the only Main Branch.');
});

test('the edit button carries the row values the modal needs, including the main flag', function () {
    $html = $this->get(route('branches.index'))->getContent();

    expect($html)->toContain('&quot;is_main&quot;:true')->toContain('&quot;is_main&quot;:false')
        ->and($html)->toContain('data-record-id="'.$this->second->id.'"')
        ->and($html)->toContain('data-action="'.route('branches.update', $this->second).'"');
});

test('a success toast is flashed only after the change is saved', function () {
    $this->from(route('branches.index'))->post(route('branches.store'), ['_modal' => 'branch-add', ...branchPayload(['name' => ''])])
        ->assertSessionMissing('toast');

    $this->from(route('branches.index'))->post(route('branches.store'), ['_modal' => 'branch-add', ...branchPayload()])
        ->assertSessionHas('toast.type', 'success');
    expect(Branch::query()->where('code', 'TB1')->exists())->toBeTrue();
});
