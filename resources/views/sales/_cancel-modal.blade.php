{{--
  Cancel Sale (L12B, plan D21): a deliberate addition to the frozen Sale Details (the prototype has no cancel action),
  built from the shared modal form components. The page includes it only for the Administrator (SalePolicy::cancel), on a
  Completed sale made today. The modal itself is the confirmation, so no script is needed: Keep Sale closes it, Cancel
  Sale posts it once (forms.js data-once), and a refused cancellation reopens it with what was typed and the message.
  Only reason and note are posted (form_complete last); the server reads everything else from the locked rows.
  @include('sales._cancel-modal', ['sale' => $sale])   with items, receipt and prescription (L14) loaded
--}}
@php
    $formError = old('_modal') === 'sale-cancel' ? $errors->first('form') : '';
    $reasons = ['' => 'Choose a reason'];
    foreach (\App\Enums\SaleCancellationReason::cases() as $reason) {
        $reasons[$reason->value] = $reason->value;
    }
    $itemCount = $sale->items->count();
    $units = (int) $sale->items->sum('quantity');
@endphp
<x-form-modal form="sale-cancel" :title="'Cancel Sale '.$sale->sale_reference.'?'" :action="route('sales.cancel', $sale)" method="PATCH" submit="Cancel Sale" submit-class="btn-danger" cancel="Keep Sale">
  @if ($formError !== '')
    <div class="alert alert-danger" role="alert" data-form-error>{{ $formError }}</div>
  @endif
  <p>This returns every unit to the batches it was sold from, voids {{ $sale->receipt ? 'receipt '.$sale->receipt->receipt_number : 'its receipt' }} and cannot be undone.</p>
  @if ($sale->prescription)
    {{-- A dispensing sale (L14, plan D23) only. --}}
    <p>Prescription {{ $sale->prescription->prescription_reference }} returns to Pending and can be dispensed again.</p>
  @endif
  <p class="small text-secondary">{{ $itemCount }} {{ $itemCount === 1 ? 'item' : 'items' }} · {{ $units }} {{ $units === 1 ? 'unit' : 'units' }} · {{ \App\Support\Money::ugx($sale->total_amount) }}</p>
  <x-form.select name="reason" label="Reason" :options="$reasons" required />
  <x-form.textarea name="note" label="Note" maxlength="1000" rows="3" help="Required when the reason is Other." />
  <input type="hidden" name="form_complete" value="1" data-default="1">
</x-form-modal>
