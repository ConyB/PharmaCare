{{--
  Record Opening Stock (L11B, plans D18 and D19): a deliberate addition to the frozen Stock Details, built from the shared
  modal form components. Administrator only (the page includes it only for MedicineBatchPolicy::adjust).
  @include('inventory.stock._opening-stock-modal', ['medicine' => $medicine, 'branch' => $branch, 'stock' => $stock, 'token' => $token, 'page' => $page])
  It creates ONE new batch of this medicine in the active branch (no supplier, no purchase) and one Adjustment In movement
  with the reason "Opening Stock". The batch number, the dates and the cost can never be changed afterwards, and the lot
  rule compares every later delivery with them, so the confirm step lists them all (stock-adjustment.js). No default
  expiry date (plan D17: a forgotten default is a patient-safety risk). The rules and messages are receiving's.
--}}
@php
    $formError = old('_modal') === 'stock-opening' ? ($errors->first('form') ?: $errors->first('form_token')) : '';
@endphp
<x-form-modal form="stock-opening" title="Record Opening Stock" :action="route('stock.opening-stock.store', $medicine)" submit="Save">
  <div hidden data-opening-context data-medicine="{{ $medicine->name }}" data-branch="{{ $branch->name }}"></div>
  <input type="hidden" name="form_token" value="{{ $token }}" data-default="{{ $token }}">
  <input type="hidden" name="form_branch_id" value="{{ $branch->id }}" data-default="{{ $branch->id }}">
  <input type="hidden" name="page" value="{{ $page }}" data-default="{{ $page }}">
  @if ($formError !== '')
    <div class="alert alert-danger" role="alert" data-form-error>{{ $formError }}</div>
  @endif
  <p class="small text-secondary">{{ $medicine->name }} · {{ $branch->name }}. Creates a new batch without a supplier or purchase.</p>
  <x-form.input name="batch_number" label="Batch Number" required maxlength="100" />
  <x-form.input name="quantity" label="Quantity" required inputmode="numeric" maxlength="10" />
  <x-form.input name="manufacture_date" label="Manufacture Date" type="date" :max="$stock->today->toDateString()" />
  <x-form.input name="expiry_date" label="Expiry Date" type="date" required :min="$stock->today->addDay()->toDateString()" max="2099-12-31" />
  <x-form.input name="unit_cost" label="Unit Cost (UGX)" required inputmode="decimal" maxlength="16" />
  <x-form.textarea name="notes" label="Note" maxlength="1000" rows="3" />
</x-form-modal>
