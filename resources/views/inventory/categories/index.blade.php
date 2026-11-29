@extends('layouts.app')
@section('title', 'Categories')

@push('styles')
  <link rel="stylesheet" href="{{ asset('assets/css/categories.css') }}">
@endpush
@push('scripts')
  <script src="{{ asset('assets/js/category-details.js') }}"></script>
@endpush

{{-- $categories: paginator. $total / $active / $inactive: whole-organization counts. $canManage: the Administrator.
     $import / $importState: the CSV import module and what its modal shows (Administrator only).
     Each category carries medicines_count (every status) and its first few medicines for the Details preview. --}}
@section('content')
  <section class="categories-page">
    <x-page-header title="Medicine Categories" subtitle="Organize medicines into manageable categories."
      :crumbs="[['label' => 'Inventory'], ['label' => 'Categories']]">
      @if ($canManage)
        <button type="button" class="btn btn-outline-primary" data-csv-open><i data-lucide="upload" aria-hidden="true"></i>Import CSV</button>
        <a class="btn btn-outline-primary" href="{{ route('imports.template', $import->slug()) }}"><i data-lucide="download" aria-hidden="true"></i>Download Template</a>
        <x-modal-button target="category-add" class="btn btn-primary"><i data-lucide="plus" aria-hidden="true"></i>Add Category</x-modal-button>
      @endif
    </x-page-header>

    <div class="summary-grid" aria-label="Category summary">
      <x-stat-card label="Total Categories" :value="$total" note="Across the medicine catalog" icon="tags" />
      <x-stat-card label="Active Categories" :value="$active" note="Available for future assignments" icon="circle-check" />
      <x-stat-card label="Inactive Categories" :value="$inactive" note="Retained for historical records" icon="circle-pause" />
    </div>

    <x-filter-bar :action="route('categories.index')" placeholder="Search categories..." label="Categories filters" search-label="Search" />

    @if ($categories->isEmpty())
      @if ($total === 0)
        <x-empty-state icon="folder-plus" title="No medicine categories yet." text="Create categories to organize the medicine catalog.">
          @if ($canManage)
            <x-modal-button target="category-add" class="btn btn-primary"><i data-lucide="plus" aria-hidden="true"></i>Add Category</x-modal-button>
          @endif
        </x-empty-state>
      @elseif (\App\Support\ListFilter::text('search') !== '')
        <x-empty-state icon="search-x" title="No categories match your search." text="Try another category name or description." :reset-url="route('categories.index')" />
      @else
        <x-empty-state icon="filter-x" title="No categories match the selected filters." text="Reset filters to restore the category list." :reset-url="route('categories.index')" />
      @endif
    @else
      <x-table-card class="categories-table" :paginator="$categories" label="records">
        <x-slot:head>
          <tr><th>Category Name</th><th>Description</th><th class="text-center">Medicines</th><th>Status</th><th>Last Updated</th><th class="table-actions">Actions</th></tr>
        </x-slot:head>

        @foreach ($categories as $category)
          @php
              $isActive = $category->status === \App\Enums\RecordStatus::Active;
              $details = [
                  'name' => $category->name,
                  'description' => $category->description,
                  'status' => $category->status->value,
                  'medicine_count' => $category->medicines_count,
                  'medicines' => $category->medicines->pluck('name')->all(),
                  'more' => max(0, $category->medicines_count - $previewLimit),
                  'created' => $category->created_at?->format('d M Y'),
                  'updated' => $category->updated_at?->format('d M Y'),
              ];
          @endphp
          <tr>
            <td><span class="category-name">{{ $category->name }}</span></td>
            <td><span class="category-description" title="{{ $category->description ?: 'No description' }}">{{ $category->description ?: '—' }}</span></td>
            <td class="text-center"><span class="medicine-count">{{ $category->medicines_count }}</span></td>
            <td><x-status-badge :status="$category->status" /></td>
            <td><span class="last-updated">{{ $category->updated_at?->format('d M Y') }}</span></td>
            <td class="table-actions">
              <span class="row-actions">
                <button class="btn btn-outline-primary" type="button" data-category-details="{{ json_encode($details, JSON_UNESCAPED_UNICODE) }}"
                  title="View {{ $category->name }}" aria-label="View {{ $category->name }}"><i data-lucide="eye" aria-hidden="true"></i></button>
                @if ($canManage)
                  <x-modal-button target="category-edit" :record="$category->id" :action="route('categories.update', $category)"
                    :values="['name' => $category->name, 'description' => $category->description, 'status' => $category->status->value]"
                    class="btn btn-outline-primary" title="Edit {{ $category->name }}" aria-label="Edit {{ $category->name }}"><i data-lucide="pencil" aria-hidden="true"></i></x-modal-button>
                  @if ($isActive)
                    <x-confirm-form :action="route('categories.deactivate', $category)" method="PATCH" title="Deactivate Category?"
                      message="This category will no longer be available for new medicine assignments. Existing medicine records will remain unchanged."
                      confirm-label="Deactivate" :label="'Deactivate '.$category->name" class="btn btn-danger"><i data-lucide="circle-pause" aria-hidden="true"></i></x-confirm-form>
                  @else
                    <x-confirm-form :action="route('categories.activate', $category)" method="PATCH" title="Activate Category?"
                      message="This category will be available for future medicine assignments."
                      confirm-label="Activate" :label="'Activate '.$category->name" class="btn btn-primary"><i data-lucide="circle-play" aria-hidden="true"></i></x-confirm-form>
                  @endif
                @endif
              </span>
            </td>
          </tr>
        @endforeach
      </x-table-card>
    @endif
  </section>

  @if ($canManage)
    {{-- Add and Edit share the same fields. --}}
    <x-form-modal form="category-add" title="Add Category" :action="route('categories.store')" submit="Add Category">
      @include('inventory.categories._fields')
    </x-form-modal>

    <x-form-modal form="category-edit" title="Edit Category" method="PUT" update-route="categories.update" submit="Save Changes">
      @include('inventory.categories._fields')
    </x-form-modal>

    <x-csv-import-modal :module="$import" :state="$importState" />
  @endif

  @push('modals')
    <div class="modal fade" id="category-details" tabindex="-1" aria-labelledby="category-details-title" aria-hidden="true">
      <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content app-modal-content">
          <div class="modal-header">
            <h2 class="modal-title h5" id="category-details-title">Category Details</h2>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
          </div>
          <div class="modal-body">
            <dl class="category-view-list">
              @foreach (['name' => 'Category Name', 'description' => 'Description', 'status' => 'Status', 'medicine_count' => 'Medicine Count', 'created' => 'Created Date', 'updated' => 'Last Updated'] as $key => $label)
                <div class="category-view-item"><dt>{{ $label }}</dt><dd data-detail="{{ $key }}"></dd></div>
              @endforeach
            </dl>
            <div class="category-medicine-preview">
              <h3>Medicines in this category</h3>
              <ul data-detail-list></ul>
              <p class="small text-secondary mt-2 mb-0" data-detail-more hidden></p>
              <p class="category-empty-notice mb-0" data-detail-empty hidden>No medicines are currently assigned to this category.</p>
            </div>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            <a class="btn btn-outline-primary" href="{{ route('medicines.index') }}"><i data-lucide="pill" aria-hidden="true"></i>View Medicines</a>
          </div>
        </div>
      </div>
    </div>
  @endpush
@endsection
