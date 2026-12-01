{{-- One item row of the purchase form. $index: the row number (or __INDEX__ in the template that JS copies). $row: the values
     (medicine_id, quantity, unit_cost as text). $label: the selected medicine's option text, if any. $errors marks a bad cell
     with a red border only (the one message line is under the table, as in the frozen screen).
     The select holds only its selected option here: purchase-form.js fills in the full medicine list once for all rows, so
     the page does not repeat thousands of options for every row. --}}
<tr data-purchase-item>
  <td>
    <select class="form-select @if ($errors->has('items.'.$index.'.medicine_id')) is-invalid @endif" name="items[{{ $index }}][medicine_id]" aria-label="Medicine" data-medicine-select>
      <option value="">Select medicine</option>
      @if ($row['medicine_id'] !== '' && $label !== null)
        <option value="{{ $row['medicine_id'] }}" selected>{{ $label }}</option>
      @endif
    </select>
  </td>
  <td><input class="form-control @if ($errors->has('items.'.$index.'.quantity')) is-invalid @endif" name="items[{{ $index }}][quantity]" type="number" min="1" step="1" inputmode="numeric" value="{{ $row['quantity'] }}" aria-label="Quantity" autocomplete="off"></td>
  <td><input class="form-control @if ($errors->has('items.'.$index.'.unit_cost')) is-invalid @endif" name="items[{{ $index }}][unit_cost]" type="number" min="0" step="0.01" inputmode="decimal" value="{{ $row['unit_cost'] }}" aria-label="Unit cost" autocomplete="off"></td>
  <td><button class="btn btn-outline-danger btn-icon" type="button" data-remove-item aria-label="Remove purchase item"><i data-lucide="trash-2" aria-hidden="true"></i></button></td>
</tr>
