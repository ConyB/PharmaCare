{{--
  Adjust / Write Off (L11B, plans D18 and D19): a deliberate addition to the frozen Stock Details, built from the shared
  modal form components. Administrator only (the page includes it only for MedicineBatchPolicy::adjust).
  @include('inventory.stock._adjust-modal', ['medicine' => $medicine, 'branch' => $branch, 'stock' => $stock, 'adjustable' => $adjustable, 'token' => $token, 'page' => $page])
  $adjustable: EVERY batch of the medicine in the active branch (table order). The option data (remaining, received,
  expired) only lets stock-adjustment.js filter the options, fill in the Expired quantity and word the confirm step: the
  server decides everything again on the locked batch. The hidden fields carry data-default so forms.js keeps them when it
  resets the modal: form_branch_id is only compared with the working branch, shown_remaining (set at the confirm step) is
  the balance the page showed, so a batch that changed since is refused.
--}}
@php
    $today = $stock->today->toDateString();
    $formError = old('_modal') === 'stock-adjust' ? ($errors->first('form') ?: $errors->first('form_token')) : '';
    $types = ['' => 'Choose a type'];
    foreach (\App\Enums\MovementType::adjustable() as $type) {
        $types[$type->value] = $type->label();
    }
    $batchOptions = ['' => 'Choose a batch'];
    $batchData = [];
    foreach ($adjustable as $option) {
        $expired = $option->expiry_date->toDateString() < $today;
        $batchOptions[$option->id] = $option->batch_number.' · Exp '.$option->expiry_date->format('d M Y').' · '.$option->quantity_remaining.' left'.($expired ? ' · Expired' : '');
        $batchData[$option->id] = ['remaining' => $option->quantity_remaining, 'received' => $option->quantity_received, 'expired' => $expired ? 1 : 0, 'number' => $option->batch_number];
    }
    $reasons = ['' => 'Choose a reason'];
    foreach (\App\Enums\StockAdjustmentReason::cases() as $reason) {
        $reasons[$reason->value] = $reason->value;
    }
@endphp
<x-form-modal form="stock-adjust" title="Adjust / Write Off" :action="route('stock.adjustments.store', $medicine)" submit="Save">
  <div hidden data-adjust-context data-medicine="{{ $medicine->name }}" data-branch="{{ $branch->name }}"></div>
  <input type="hidden" name="form_token" value="{{ $token }}" data-default="{{ $token }}">
  <input type="hidden" name="form_branch_id" value="{{ $branch->id }}" data-default="{{ $branch->id }}">
  <input type="hidden" name="page" value="{{ $page }}" data-default="{{ $page }}">
  <input type="hidden" name="shown_remaining" value="" data-default="">
  @if ($formError !== '')
    <div class="alert alert-danger" role="alert" data-form-error>{{ $formError }}</div>
  @endif
  <p class="small text-secondary">{{ $medicine->name }} · {{ $branch->name }}</p>
  <x-form.select name="type" label="Type" :options="$types" required />
  <x-form.select name="batch_id" label="Batch" :options="$batchOptions" :option-data="$batchData" required />
  <x-form.input name="quantity" label="Quantity" required inputmode="numeric" maxlength="10" />
  <p class="form-text mt-n2 mb-3" data-quantity-hint hidden></p>
  <div data-reason-field>
    <x-form.select name="reason" label="Reason" :options="$reasons" required />
  </div>
  <x-form.textarea name="notes" label="Note" maxlength="1000" rows="3" help="Required, except for Expired Stock." />
</x-form-modal>
