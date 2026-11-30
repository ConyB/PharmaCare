{{-- The Add / Edit Customer form (a full page, not a modal). $customer is null when adding. It posts a hidden _page_form so a
     failed save shows the shared "Please correct the highlighted fields." toast, and keeps the typed values (old input).
     The status is not a field: a new customer is Active and an edit never changes it (Activate / Deactivate is on the list).
     The Notes field is not rendered at all for a user who may not see notes (CustomerPolicy::viewNotes), so the Cashier's
     form carries no notes and nothing of the stored notes. --}}
@php
    $edit = $customer !== null;
@endphp
<article class="app-card customer-form-card">
  <form method="POST" action="{{ $edit ? route('customers.update', $customer) : route('customers.store') }}" data-once novalidate>
    @csrf
    @if ($edit) @method('PUT') @endif
    <input type="hidden" name="_page_form" value="customer">

    <div class="customer-form-grid">
      <x-form.input name="name" label="Customer Name" required maxlength="150" autocomplete="name" :default="$customer?->name ?? ''" />
      <x-form.input name="phone" label="Phone" maxlength="30" inputmode="tel" autocomplete="tel" help="Optional contact number, up to 30 characters." :default="$customer?->phone ?? ''" />
      <x-form.input name="email" label="Email" maxlength="150" inputmode="email" autocomplete="email" :default="$customer?->email ?? ''" />
      <x-form.textarea name="address" label="Address" rows="3" maxlength="1000" autocomplete="street-address" :default="$customer?->address ?? ''" />
      @can('viewNotes', \App\Models\Customer::class)
        <div class="customer-form-wide">
          <x-form.textarea name="notes" label="Notes" rows="4" maxlength="1000" :default="$customer?->notes ?? ''" />
        </div>
      @endcan
    </div>

    <div class="customer-form-actions">
      <a class="btn btn-secondary" href="{{ $edit ? route('customers.show', $customer) : route('customers.index') }}">Cancel</a>
      <button class="btn btn-primary" type="submit"><i data-lucide="{{ $edit ? 'save' : 'user-plus' }}" aria-hidden="true"></i>{{ $edit ? 'Save Changes' : 'Add Customer' }}</button>
    </div>
  </form>
</article>
