{{-- One batch row of the Receive Stock form (the frozen receiving-batch-table row). $itemId: the purchase item (or __ITEM__ in
     the template that receive-form.js copies). $index: the row number (or __ROW__). $row: the values as text. $errors marks a
     bad cell with a red border only: the messages are the item line and the line under the cards, as in the frozen screen.
     The min/max dates only help the date picker; the server decides. --}}
@php
    $name = fn (string $field): string => 'items['.$itemId.'][batches]['.$index.']['.$field.']';
    $bad = fn (string $field): string => $errors->has('items.'.$itemId.'.batches.'.$index.'.'.$field) ? ' is-invalid' : '';
@endphp
<tr data-batch-row>
  <td><input class="form-control{{ $bad('batch_number') }}" name="{{ $name('batch_number') }}" value="{{ $row['batch_number'] }}" maxlength="100" aria-label="Batch number" autocomplete="off" required></td>
  <td><input class="form-control{{ $bad('quantity_received') }}" name="{{ $name('quantity_received') }}" type="number" min="1" step="1" inputmode="numeric" value="{{ $row['quantity_received'] }}" aria-label="Quantity" autocomplete="off" required data-quantity></td>
  <td><input class="form-control{{ $bad('manufacture_date') }}" name="{{ $name('manufacture_date') }}" type="date" min="{{ \App\Support\ReceivingFieldRules::EARLIEST_MANUFACTURE_DATE }}" max="{{ now()->toDateString() }}" value="{{ $row['manufacture_date'] }}" aria-label="Manufacture date"></td>
  <td><input class="form-control{{ $bad('expiry_date') }}" name="{{ $name('expiry_date') }}" type="date" min="{{ now()->addDay()->toDateString() }}" max="{{ \App\Support\ReceivingFieldRules::LATEST_EXPIRY_DATE }}" value="{{ $row['expiry_date'] }}" aria-label="Expiry date" required></td>
  <td><button class="btn btn-outline-primary btn-icon" type="button" data-remove-batch aria-label="Remove batch"><i data-lucide="x" aria-hidden="true"></i></button></td>
</tr>
