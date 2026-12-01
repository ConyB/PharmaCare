/* Receive Stock helper: add and remove batch rows and keep each item's "Batch total: N / N" up to date.
   The confirm dialog and the submit are forms.js (data-confirm-form). Nothing here decides anything: totals, dates,
   limits and every rule are enforced by the server, which ignores what this script does. */
(() => {
  const form = document.getElementById('receiveForm');
  if (!form) return;

  const template = document.getElementById('receiveBatchTemplate');
  const perItem = Number(form.dataset.maxBatchesPerItem) || 20;
  const maxRows = Number(form.dataset.maxBatches) || 200;
  const toast = (type, message) => window.PharmaCareComponents?.showToast?.(type, message);
  // Row numbers only need to differ within an item; starting past every existing row keeps them unique.
  let nextRow = form.querySelectorAll('[data-batch-row]').length;

  function updateTotal(box) {
    const ordered = Number(box.querySelector('[data-ordered]').textContent);
    const received = [...box.querySelectorAll('[data-quantity]')].reduce((sum, input) => sum + (Number(input.value) || 0), 0);
    box.querySelector('[data-total]').textContent = `${received} / ${ordered}`;
  }

  form.addEventListener('click', event => {
    const add = event.target.closest('[data-add-batch]');
    if (add) {
      const box = add.closest('[data-item]');
      if (box.querySelectorAll('[data-batch-row]').length >= perItem) {
        toast('warning', `An item can have at most ${perItem} batches.`);
        return;
      }
      if (form.querySelectorAll('[data-batch-row]').length >= maxRows) {
        toast('warning', `A receive can have at most ${maxRows} batches.`);
        return;
      }
      const row = template.content.firstElementChild.cloneNode(true);
      row.querySelectorAll('[name]').forEach(field => {
        field.name = field.name.replace('__ITEM__', box.dataset.item).replace('__ROW__', String(nextRow));
      });
      nextRow += 1;
      box.querySelector('[data-batches]').append(row);
      window.PharmaCareComponents?.refreshIcons?.(row);
      updateTotal(box);
      row.querySelector('input')?.focus();
      return;
    }

    // The last row of an item cannot be removed (the button does nothing, as in the frozen screen).
    const remove = event.target.closest('[data-remove-batch]');
    if (remove) {
      const box = remove.closest('[data-item]');
      if (box.querySelectorAll('[data-batch-row]').length > 1) {
        remove.closest('[data-batch-row]').remove();
        updateTotal(box);
      }
    }
  });

  form.addEventListener('input', event => {
    if (event.target.matches('[data-quantity]')) updateTotal(event.target.closest('[data-item]'));
  });
})();
