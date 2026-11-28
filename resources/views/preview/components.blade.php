@extends('layouts.app')
@section('title', 'Components Preview')

{{-- Developer-only (local and testing). Invented placeholder text; the demo forms validate and toast but save nothing. --}}
@section('content')
  <x-page-header title="Components Preview" subtitle="Try the shared components. Nothing on this page is saved." :crumbs="[['label' => 'Developer'], ['label' => 'Components Preview']]">
    <x-modal-button target="preview-add" class="btn btn-primary"><i data-lucide="plus" aria-hidden="true"></i>Add Sample Item</x-modal-button>
  </x-page-header>

  <div class="summary-grid" aria-label="Summary">
    <x-stat-card label="Sample Total" :value="$items->total()" note="Placeholder figure" icon="tags" />
    <x-stat-card label="Sample Active" value="6" note="Placeholder figure" icon="circle-check" tone="success" />
    <x-stat-card label="Empty Figure" note="Shows a dash until a real figure exists" icon="circle-pause" tone="warning" />
  </div>

  <x-filter-bar :action="route('preview.components')" placeholder="Search sample items..." label="Sample filters" />

  @if ($items->isEmpty())
    <x-empty-state icon="filter-x" title="No sample items match the selected filters." text="Reset filters to restore the list." :reset-url="route('preview.components')" />
  @else
    <x-table-card :paginator="$items" label="sample items">
      <x-slot:head>
        <tr><th>Name</th><th>Description</th><th>Status</th><th class="table-actions">Actions</th></tr>
      </x-slot:head>
      @foreach ($items as $item)
        <tr>
          <td>{{ $item['name'] }}</td>
          <td>{{ $item['description'] }}</td>
          <td><x-status-badge :status="$item['status']" /></td>
          <td class="table-actions">
            <span class="row-actions">
              <x-modal-button target="preview-edit" :record="$item['id']" :action="route('preview.update', $item['id'])"
                :values="['name' => $item['name'], 'description' => $item['description'], 'status' => $item['status']]"
                class="btn btn-outline-primary" title="Edit {{ $item['name'] }}" aria-label="Edit {{ $item['name'] }}"><i data-lucide="pencil" aria-hidden="true"></i></x-modal-button>
              <x-confirm-form :action="route('preview.toggle', $item['id'])" method="PATCH"
                :title="$item['status'] === 'Active' ? 'Deactivate item?' : 'Activate item?'"
                message="This is a demo. Nothing will be saved."
                :confirm-label="$item['status'] === 'Active' ? 'Deactivate' : 'Activate'"
                :label="($item['status'] === 'Active' ? 'Deactivate ' : 'Activate ').$item['name']"
                class="btn {{ $item['status'] === 'Active' ? 'btn-danger' : 'btn-primary' }}">
                <i data-lucide="{{ $item['status'] === 'Active' ? 'circle-pause' : 'circle-play' }}" aria-hidden="true"></i>
              </x-confirm-form>
            </span>
          </td>
        </tr>
      @endforeach
    </x-table-card>
  @endif

  <section class="mt-4" aria-label="Empty states">
    <h2 class="h6 mb-3">Empty state: no records</h2>
    <x-empty-state icon="folder-plus" title="No sample items yet." text="Create one to begin.">
      <x-modal-button target="preview-add" class="btn btn-primary"><i data-lucide="plus" aria-hidden="true"></i>Add Sample Item</x-modal-button>
    </x-empty-state>
  </section>

  <x-form-modal form="preview-add" title="Add Sample Item" :action="route('preview.store')" submit="Add Sample Item">
    <x-form.input name="name" label="Name" required maxlength="120" />
    <x-form.textarea name="description" label="Description" maxlength="500" />
    <x-form.select name="status" label="Status" :options="['Active' => 'Active', 'Inactive' => 'Inactive']" default="Active" />
  </x-form-modal>

  <x-form-modal form="preview-edit" title="Edit Sample Item" method="PUT" update-route="preview.update" submit="Save Changes">
    <x-form.input name="name" label="Name" required maxlength="120" />
    <x-form.textarea name="description" label="Description" maxlength="500" />
    <x-form.select name="status" label="Status" :options="['Active' => 'Active', 'Inactive' => 'Inactive']" default="Active" />
  </x-form-modal>
@endsection
