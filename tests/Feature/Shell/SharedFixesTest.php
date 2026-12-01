<?php

use App\Enums\RecordStatus;
use App\Support\ListFilter;
use Illuminate\Support\ViewErrorBag;

// Fixes carried from the L3 review: non-text query values, checkbox and display-only fields, opt-in component props.

test('list filters accept plain text only', function () {
    $this->get('/up?search[]=a&status[]=Active');
    expect(ListFilter::text('search'))->toBe('')
        ->and(ListFilter::status())->toBeNull();

    $this->get('/up?search=%20%20Abc%20&status=Inactive');
    expect(ListFilter::text('search'))->toBe('Abc')
        ->and(ListFilter::status())->toBe(RecordStatus::Inactive);
});

test('the LIKE pattern finds the text literally', function () {
    expect(ListFilter::like('50%_off'))->toBe('%50\%\_off%')
        ->and(ListFilter::like('a\b'))->toBe('%a\\\\b%');
});

test('the preview page survives array query values', function () {
    [$organization, $branch] = organizationWithMainBranch();
    $this->actingAs(userWithRole('admin', $organization, $branch))
        ->get(route('preview.components', ['search' => ['a'], 'status' => ['Active'], 'page' => ['2']]))
        ->assertOk()
        ->assertDontSee('Reset Filters');
});

test('the filter bar takes extra classes and a search label', function () {
    $this->blade('<x-filter-bar action="/x" class="branch-filters" search-label="Search branches" />')
        ->assertSee('class="filter-bar mb-3 branch-filters"', false)
        ->assertSee('>Search branches</label>', false);
});

test('the page header takes extra classes and keeps its own', function () {
    $this->blade('<x-page-header title="T" class="branches-header" />')->assertSee('class="page-header branches-header"', false);
});

test('the status badge and the empty state have opt-in variants and unchanged defaults', function () {
    $this->blade('<x-status-badge status="Active" :icon="false" />')->assertDontSee('data-lucide', false);
    $this->blade('<x-status-badge status="Active" />')->assertSee('data-lucide="circle-check"', false);
    $this->blade('<x-empty-state icon="x" title="T" text="t" :card="false" />')->assertDontSee('app-card', false)->assertSee('empty-state', false);
    $this->blade('<x-empty-state icon="x" title="T" text="t" />')->assertSee('app-card', false);
});

test('a checkbox keeps its default, and locks only when it is lockable and told so', function () {
    $this->blade('<x-form.checkbox name="is_main" label="Main" :default="true" />')->assertSee('checked', false)->assertSee('data-default="1"', false);
    $this->blade('<x-form.checkbox name="is_main" label="Main" />')->assertDontSee('checked', false);
    $this->blade('<x-form.checkbox name="is_main" label="Main" lockable :locked="true" help="A" locked-help="B" />')
        ->assertSee('checked', false)->assertSee('disabled', false)->assertSee('data-lock-when-record-true', false);
    $this->blade('<x-form.checkbox name="is_main" label="Main" :locked="true" />')->assertDontSee('disabled', false);
});

test('a display-only select is disabled and marked', function () {
    $data = ['options' => ['Active' => 'Active', 'Inactive' => 'Inactive']];
    view()->share('errors', new ViewErrorBag);

    $this
        ->blade('<x-form.select name="status" label="Status" :options="$options" default="Active" :display-only="true" />', $data)
        ->assertSee('data-display-only', false)
        ->assertSee('<option value="Active" selected>', false);

});

test('a select gives options escaped data attributes only when asked (L11B option-data)', function () {
    $data = ['options' => ['' => 'Choose', '7' => 'Seven'], 'extra' => ['7' => ['remaining' => 3, 'number' => '"<b>']]];
    view()->share('errors', new ViewErrorBag);

    $this->blade('<x-form.select name="batch_id" label="Batch" :options="$options" :option-data="$extra" />', $data)
        ->assertSee('data-remaining="3" data-number="&quot;&lt;b&gt;">Seven</option>', false)
        ->assertSee('<option value="" selected>Choose</option>', false);
    $this->blade('<x-form.select name="batch_id" label="Batch" :options="$options" />', $data)->assertDontSee('data-remaining', false);
});
