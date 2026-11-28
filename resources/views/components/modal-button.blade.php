{{--
  A button that opens a <x-form-modal>. For Edit, give the record id, the update URL and ONLY the named form
  fields to fill. They are escaped here and set as field values (never as HTML) by forms.js.
  <x-modal-button target="category-add" class="btn btn-primary">Add Category</x-modal-button>
  <x-modal-button target="category-edit" :record="$category->id" :action="route('categories.update', $category)"
      :values="['name' => $category->name, 'description' => $category->description]" class="btn btn-outline-primary" title="Edit">...</x-modal-button>
--}}
@props(['target', 'record' => null, 'action' => null, 'values' => null])
<button type="button" data-modal-open="{{ $target }}"
  @if ($record !== null) data-record-id="{{ $record }}" @endif
  @if ($action) data-action="{{ $action }}" @endif
  @if ($values !== null) data-values="{{ json_encode($values, JSON_UNESCAPED_UNICODE) }}" @endif
  {{ $attributes }}>{{ $slot }}</button>
