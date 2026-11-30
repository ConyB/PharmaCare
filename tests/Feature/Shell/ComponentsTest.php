<?php

use App\Enums\RecordStatus;

test('the page header shows chevron crumbs, links only where a url is given and the title', function () {
    $this->blade('<x-page-header title="Medicine Categories" subtitle="Organize." :crumbs="$crumbs"><button>Add</button></x-page-header>', [
        'crumbs' => [['label' => 'Inventory'], ['label' => 'Home', 'url' => '/dashboard'], ['label' => 'Categories']],
    ])
        ->assertSee('<h1>Medicine Categories</h1>', false)
        ->assertSee('<span>Inventory</span>', false)
        ->assertSee('<a href="/dashboard">Home</a>', false)
        ->assertSee('<span aria-current="page">Categories</span>', false)
        ->assertSee('data-lucide="chevron-right"', false)
        ->assertSee('page-header-actions', false);
});

test('the page header without actions renders no action block and escapes the title', function () {
    $this->blade('<x-page-header :title="$title" />', ['title' => '<b>x</b>'])
        ->assertDontSee('page-header-actions', false)
        ->assertDontSee('<b>x</b>', false);
});

test('the stat card shows a dash by default and a given value otherwise', function () {
    $this->blade('<x-stat-card label="Total" icon="tags" />')->assertSee('<strong class="stat-value">—</strong>', false);
    $this->blade('<x-stat-card label="Total" icon="tags" :value="3" note="All" />')
        ->assertSee('<strong class="stat-value">3</strong>', false)
        ->assertSee('<span class="stat-note">All</span>', false);
});

test('the status badge renders text and enum statuses', function () {
    $this->blade('<x-status-badge status="Active" />')->assertSee('badge-status success', false)->assertSee('Active');
    $this->blade('<x-status-badge :status="$status" />', ['status' => RecordStatus::Inactive])->assertSee('badge-status neutral', false)->assertSee('Inactive');
    $this->blade('<x-status-badge status="<i>x</i>" />')->assertDontSee('<i>x</i>', false);
});

test('the empty state shows a reset button only when given a reset url', function () {
    $this->blade('<x-empty-state icon="folder-plus" title="No records." text="Create one." />')
        ->assertSee('No records.')
        ->assertDontSee('Reset Filters');
    $this->blade('<x-empty-state icon="filter-x" title="No match." text="Reset." reset-url="/list" />')
        ->assertSee('href="/list"', false)
        ->assertSee('Reset Filters');
    $this->blade('<x-empty-state icon="x" title="T" text="T"><button>Add</button></x-empty-state>')->assertSee('<button>Add</button>', false);
});

test('the filter bar is a GET form whose reset button shows only while a filter is active', function () {
    [$organization, $branch] = organizationWithMainBranch();
    $this->actingAs(userWithRole('admin', $organization, $branch));

    $plain = $this->get(route('preview.components'))->getContent();
    expect($plain)->toContain('method="GET"')
        ->and($plain)->toContain('data-auto-submit')
        ->and($plain)->toContain('>Search</button>')
        ->and($plain)->not->toContain('Reset Filters');

    $filtered = $this->get(route('preview.components', ['status' => 'Active']))->getContent();
    expect($filtered)->toContain('Reset Filters')
        ->and($filtered)->toContain('<option value="Active" selected>');
});

test('the filter bar still counts an extra non-empty query value as active when the page gives no answer of its own', function () {
    [$organization, $branch] = organizationWithMainBranch();
    $this->actingAs(userWithRole('admin', $organization, $branch));

    // Users passes :active, so this default is what every other module keeps.
    expect($this->get(route('preview.components', ['extra' => 'all']))->getContent())->toContain('Reset Filters');
});

test('the filter bar escapes the search text', function () {
    [$organization, $branch] = organizationWithMainBranch();

    $this->actingAs(userWithRole('admin', $organization, $branch))
        ->get(route('preview.components', ['search' => '"><script>alert(1)</script>']))
        ->assertDontSee('<script>alert(1)</script>', false);
});

test('filters that match nothing show the no-results empty state', function () {
    [$organization, $branch] = organizationWithMainBranch();

    $this->actingAs(userWithRole('admin', $organization, $branch))
        ->get(route('preview.components', ['search' => 'zzz-no-match']))
        ->assertSee('No sample items match the selected filters.')
        ->assertSee('Reset Filters');
});

test('pagination shows the range and keeps the filters in every page link', function () {
    [$organization, $branch] = organizationWithMainBranch();
    $this->actingAs(userWithRole('admin', $organization, $branch));

    $html = $this->get(route('preview.components', ['status' => 'Active']))->getContent();

    expect($html)->toContain('Showing 1–5 of 6 sample items')
        ->and($html)->toContain('status=Active&amp;page=2')
        ->and($html)->toContain('page-item disabled');

    $this->get(route('preview.components', ['status' => 'Active', 'page' => 2]))
        ->assertSee('Showing 6–6 of 6 sample items')
        ->assertSee('status=Active&amp;page=1', false);
});

test('form fields show their own error and old input only for the failed modal', function () {
    [$organization, $branch] = organizationWithMainBranch();
    $this->actingAs(userWithRole('admin', $organization, $branch))
        ->from(route('preview.components'))
        ->post(route('preview.store'), ['_modal' => 'preview-add', 'name' => str_repeat('a', 130), 'status' => 'Active']);

    $html = $this->get(route('preview.components'))->getContent();

    expect($html)->toContain('Name must not exceed 120 characters.')
        ->and($html)->toContain('id="preview-add-name"')
        ->and($html)->toContain('id="preview-edit-name"')
        ->and(substr_count($html, str_repeat('a', 130)))->toBe(1);
});
