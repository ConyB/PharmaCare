{{--
  Add / edit modal form. Plain POST then redirect: CSRF, method spoofing and double-submit protection are built in.
  When validation fails, the same modal reopens by itself with its errors and old input (public/assets/js/forms.js),
  and the shell shows the one "Please correct the highlighted fields." toast.

  Add:   <x-form-modal form="category-add" title="Add Category" :action="route('categories.store')" submit="Add Category">
           <x-form.input name="name" label="Category Name" required />
         </x-form-modal>
         opened by <x-modal-button target="category-add">Add Category</x-modal-button>
  Edit:  <x-form-modal form="category-edit" title="Edit Category" method="PUT" update-route="categories.update" submit="Save Changes"> ...same fields... </x-form-modal>
         opened by <x-modal-button target="category-edit" :record="$category->id" :action="route('categories.update', $category)" :values="['name' => $category->name]">
  Each modal needs a unique `form` name on the page. The record id is only used to pick the route when an edit
  is reopened; the update route itself still scopes and authorizes the record.
  Optional: cancel="Keep Sale" (the dismiss button's text, default "Cancel") and submit-class="btn-danger" (default
  "btn-primary") for a destructive confirmation such as Cancel Sale (L12B).
--}}
@props(['form', 'title', 'action' => '', 'method' => 'POST', 'updateRoute' => null, 'submit' => 'Save', 'size' => null, 'cancel' => 'Cancel', 'submitClass' => 'btn-primary'])
@php
    $failed = old('_modal') === $form;
    $failedRecord = $failed && $updateRoute ? (int) old('_record') : null;
    $formAction = $failedRecord ? route($updateRoute, $failedRecord) : $action;
@endphp
@push('modals')
  <div class="modal fade" id="{{ $form }}" tabindex="-1" aria-labelledby="{{ $form }}-title" aria-hidden="true" data-form-modal @if ($failed) data-reopen @endif @if ($failedRecord) data-failed-record="{{ $failedRecord }}" @endif>
    <div class="modal-dialog modal-dialog-centered {{ $size ? 'modal-'.$size : '' }}">
      <div class="modal-content app-modal-content">
        <form method="POST" action="{{ $formAction }}" data-once novalidate>
          @csrf
          @if (strtoupper($method) !== 'POST') @method($method) @endif
          <input type="hidden" name="_modal" value="{{ $form }}">
          @if ($updateRoute)<input type="hidden" name="_record" value="{{ $failedRecord }}">@endif
          <div class="modal-header">
            <h2 class="modal-title h5" id="{{ $form }}-title">{{ $title }}</h2>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
          </div>
          <div class="modal-body">{{ $slot }}</div>
          <div class="modal-footer">
            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ $cancel }}</button>
            <button type="submit" class="btn {{ $submitClass }}">{{ $submit }}</button>
          </div>
        </form>
      </div>
    </div>
  </div>
@endpush
