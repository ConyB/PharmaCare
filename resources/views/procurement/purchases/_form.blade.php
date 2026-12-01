{{-- The New / Edit Draft purchase form (a full page). $purchase is null when adding. $branch: the working branch (shown read-only: it
     is fixed when the purchase is created). $suppliers / $medicines: the Active ones plus the Draft's current ones. $rows: the item
     rows to show. $token (adding): the one-time save token. The form posts hidden markers: _page_form (the shared error toast),
     the token or the version it was opened with, the branch it showed (compared with the server's, never used), and
     form_complete as the LAST field, so a request cut off by PHP's max_input_vars is refused instead of saved with rows missing. --}}
@php
    $edit = $purchase !== null;
    // The markers keep what the form was opened with after a failed save, but only plain text is ever printed.
    $marker = fn (string $key, string $fallback): string => is_string(old($key)) ? old($key) : $fallback;
    $supplierOptions = ['' => 'Select supplier'] + $suppliers->pluck('name', 'id')->all();
    $medicineLabel = fn (mixed $id): ?string => ($found = $medicines->firstWhere('id', (int) $id)) ? $found->name.' · '.$found->strength : null;
    $formError = $errors->first('form') ?: $errors->first('form_token') ?: $errors->first('form_version');
@endphp
@push('scripts')
  <script>window.PurchaseMedicineOptions = @js($medicines->map(fn ($medicine) => ['id' => $medicine->id, 'label' => $medicine->name.' · '.$medicine->strength])->values());</script>
  <script src="{{ asset('assets/js/purchase-form.js') }}"></script>
@endpush

<form id="purchaseForm" method="POST" action="{{ $edit ? route('purchases.update', $purchase) : route('purchases.store') }}" data-once novalidate data-max-items="{{ $maxItems }}">
  @csrf
  @if ($edit) @method('PUT') @endif
  <input type="hidden" name="_page_form" value="purchase">
  @if ($edit)
    <input type="hidden" name="form_version" value="{{ $marker('form_version', (string) ($purchase->updated_at?->getTimestamp() ?? 0)) }}">
  @else
    <input type="hidden" name="form_token" value="{{ $marker('form_token', $token) }}">
    <input type="hidden" name="form_branch_id" value="{{ $branch->id }}">
  @endif

  @if ($formError)
    <div class="alert alert-danger" role="alert">{{ $formError }}</div>
  @endif

  <article class="app-card purchase-form-card">
    <h2>Purchase Information</h2>
    <div class="medicine-form-grid">
      <div>
        <label class="form-label" for="purchaseBranch">Branch</label>
        <input class="form-control" id="purchaseBranch" value="{{ $branch->name }}" readonly aria-label="Purchase branch">
        <div class="form-text">Branch is fixed when the purchase is created.</div>
      </div>
      <x-form.select name="supplier_id" label="Supplier" required :options="$supplierOptions" :default="(string) ($purchase?->supplier_id ?? '')" />
      <x-form.input name="purchase_date" label="Purchase Date" required type="date" min="2000-01-01" :max="now()->toDateString()" :default="$purchase?->purchase_date->format('Y-m-d') ?? now()->toDateString()" />
      <x-form.input name="supplier_invoice_number" label="Supplier Invoice Number" maxlength="100" :default="$purchase?->supplier_invoice_number ?? ''" />
      <div class="full-span">
        <x-form.textarea name="notes" label="Notes" maxlength="1000" rows="3" :default="$purchase?->notes ?? ''" />
      </div>
    </div>
  </article>

  <article class="app-card table-card purchases-table mt-3">
    <div class="p-3 d-flex align-items-center justify-content-between">
      <div>
        <h2 class="h6 mb-1">Purchase Items</h2>
        <p class="text-secondary mb-0">Items inherit the purchase branch.</p>
      </div>
      <button class="btn btn-outline-primary" type="button" data-add-item><i data-lucide="plus" aria-hidden="true"></i>Add Item</button>
    </div>
    <div class="table-responsive">
      <table class="table app-table">
        <thead><tr><th>Medicine *</th><th class="numeric">Quantity *</th><th class="numeric">Unit Cost *</th><th></th></tr></thead>
        <tbody id="purchaseItems">
          @foreach ($rows as $index => $row)
            @include('procurement.purchases._item-row', ['index' => $index, 'row' => $row, 'label' => $medicineLabel($row['medicine_id'])])
          @endforeach
        </tbody>
      </table>
    </div>
    <div class="invalid-feedback d-block px-3 pb-3" data-form-error>{{ $errors->first('items') }}</div>
  </article>

  <template id="purchaseItemTemplate">
    @include('procurement.purchases._item-row', ['index' => '__INDEX__', 'row' => ['medicine_id' => '', 'quantity' => '', 'unit_cost' => ''], 'label' => null])
  </template>

  <div class="purchase-form-actions">
    <a class="btn btn-secondary" href="{{ $edit ? route('purchases.show', $purchase) : route('purchases.index') }}">Cancel</a>
    <button class="btn btn-primary" type="submit"><i data-lucide="save" aria-hidden="true"></i>{{ $edit ? 'Save Changes' : 'Create Draft Purchase' }}</button>
  </div>

  {{-- Always the LAST field of the form. --}}
  <input type="hidden" name="form_complete" value="1">
</form>
