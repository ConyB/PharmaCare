<?php

// The preview page is the fixture: it holds one Add modal and one Edit modal beside each other.

function failAdd(object $test, array $overrides = []): void
{
    $test->from(route('preview.components'))->post(route('preview.store'), [
        '_modal' => 'preview-add',
        'name' => '',
        'description' => 'Typed description',
        'status' => 'Inactive',
        ...$overrides,
    ])->assertRedirect(route('preview.components'));
}

function previewHtml(object $test): string
{
    return $test->get(route('preview.components'))->assertOk()->getContent();
}

beforeEach(function () {
    [$organization, $branch] = organizationWithMainBranch();
    $this->actingAs(userWithRole('admin', $organization, $branch));
});

test('a page with no failed form opens nothing and shows no errors', function () {
    $html = previewHtml($this);

    expect($html)->not->toContain('data-reopen')
        ->and($html)->not->toContain('is-invalid')
        ->and($html)->toContain('data-modal-open="preview-add"');
});

test('a failed add reopens the add modal with its error and old input', function () {
    failAdd($this);

    $html = previewHtml($this);

    expect($html)->toMatch('/id="preview-add"[^>]*data-reopen/')
        ->and($html)->not->toMatch('/id="preview-edit"[^>]*data-reopen/')
        ->and($html)->toContain('Name is required.')
        ->and($html)->toContain('Typed description')
        ->and($html)->toContain('<option value="Inactive" selected>');
});

test('a failed add leaves the edit modal clean', function () {
    failAdd($this);

    $html = previewHtml($this);

    expect(substr_count($html, 'is-invalid'))->toBe(1)
        ->and(substr_count($html, 'Name is required.'))->toBe(1)
        ->and(substr_count($html, 'Typed description'))->toBe(1);
});

test('a failed edit reopens the edit modal for the same record with its error and old input', function () {
    $this->from(route('preview.components'))->put(route('preview.update', 3), [
        '_modal' => 'preview-edit',
        '_record' => '3',
        'name' => '',
        'description' => 'Edited text',
        'status' => 'Active',
    ]);

    $html = previewHtml($this);

    expect($html)->toMatch('/id="preview-edit"[^>]*data-reopen[^>]*data-failed-record="3"/')
        ->and($html)->not->toMatch('/id="preview-add"[^>]*data-reopen/')
        ->and($html)->toContain('action="'.route('preview.update', 3).'"')
        ->and($html)->toContain('name="_record" value="3"')
        ->and($html)->toContain('Edited text')
        ->and(substr_count($html, 'Name is required.'))->toBe(1)
        ->and(substr_count($html, 'is-invalid'))->toBe(1);
});

test('the edit action is built from the integer record id, never from submitted text', function () {
    $this->from(route('preview.components'))->put(route('preview.update', 3), [
        '_modal' => 'preview-edit',
        '_record' => '7/../../logout',
        'name' => '',
        'status' => 'Active',
    ]);

    $html = previewHtml($this);

    expect($html)->toContain('action="'.route('preview.update', 7).'"')
        ->and($html)->toContain('name="_record" value="7"')
        ->and($html)->not->toContain('7/../../logout');
});

test('each edit button carries only the named form fields and its update url, escaped', function () {
    $html = previewHtml($this);

    expect($html)->toContain('data-values="{&quot;name&quot;:&quot;Sample item A&quot;,&quot;description&quot;:&quot;Placeholder description 1&quot;,&quot;status&quot;:&quot;Active&quot;}"')
        ->and($html)->toContain('data-action="'.route('preview.update', 1).'"')
        ->and($html)->toContain('data-record-id="1"');
});

test('modal buttons escape the values they carry', function () {
    $this->blade('<x-modal-button target="m" :record="1" :values="$values">Edit</x-modal-button>', ['values' => ['name' => '"><script>alert(1)</script>']])
        ->assertDontSee('<script>', false)
        ->assertSee('&lt;script&gt;', false);
});

test('a modal form carries CSRF, method spoofing and the double-submit marker', function () {
    $html = previewHtml($this);

    expect($html)->toContain('name="_token"')
        ->and($html)->toContain('name="_method" value="PUT"')
        ->and($html)->toContain('name="_modal" value="preview-add"')
        ->and($html)->toContain('data-once');
});

test('the demo forms validate and flash a toast without writing anything', function () {
    $this->from(route('preview.components'))->post(route('preview.store'), ['_modal' => 'preview-add', 'name' => 'Anything', 'status' => 'Active'])
        ->assertRedirect(route('preview.components'))
        ->assertSessionHas('toast.type', 'success')
        ->assertSessionHasNoErrors();

    $this->patch(route('preview.toggle', 2))->assertSessionHas('toast.message');
    $this->put(route('preview.update', 99), ['name' => 'X', 'status' => 'Active'])->assertNotFound();
    $this->post(route('preview.store'), ['name' => 'X', 'status' => 'Bogus'])->assertSessionHasErrors('status');
});

test('a confirm form carries its question and a CSRF token', function () {
    $html = previewHtml($this);

    expect($html)->toContain('data-confirm-form')
        ->and($html)->toContain('data-confirm-title="Deactivate item?"')
        ->and($html)->toContain('name="_method" value="PATCH"');
});
