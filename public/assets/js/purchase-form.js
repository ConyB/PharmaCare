/* New / Edit Draft purchase form helper: add and remove item rows, and fill each medicine list once.
   The medicine options come from the server (window.PurchaseMedicineOptions); text is set with textContent, never as HTML.
   Nothing here decides anything: totals, limits and every rule are enforced by the server, which ignores what this script does. */
(() => {
  const form = document.getElementById('purchaseForm');
  if (!form) return;

  const body = document.getElementById('purchaseItems');
  const template = document.getElementById('purchaseItemTemplate');
  const options = Array.isArray(window.PurchaseMedicineOptions) ? window.PurchaseMedicineOptions : [];
  const maxItems = Number(form.dataset.maxItems) || 100;
  const toast = (type, message) => window.PharmaCareComponents?.showToast?.(type, message);
  let nextIndex = body.querySelectorAll('[data-purchase-item]').length;

  // Fills one select with every medicine, keeping the selected one.
  function fillMedicines(select) {
    const selected = select.value;
    select.replaceChildren(new Option('Select medicine', ''));
    options.forEach(option => select.append(new Option(option.label, String(option.id))));
    select.value = selected;
    if (select.value !== selected) select.value = '';
  }

  body.querySelectorAll('[data-medicine-select]').forEach(fillMedicines);

  form.querySelector('[data-add-item]')?.addEventListener('click', () => {
    if (body.querySelectorAll('[data-purchase-item]').length >= maxItems) {
      toast('warning', `A purchase can have at most ${maxItems} items.`);
      return;
    }
    const row = template.content.firstElementChild.cloneNode(true);
    row.querySelectorAll('[name]').forEach(field => { field.name = field.name.replace('__INDEX__', String(nextIndex)); });
    nextIndex += 1;
    fillMedicines(row.querySelector('[data-medicine-select]'));
    body.append(row);
    window.PharmaCareComponents?.refreshIcons?.(row);
    row.querySelector('select')?.focus();
  });

  body.addEventListener('click', event => {
    const remove = event.target.closest('[data-remove-item]');
    if (!remove) return;
    if (body.querySelectorAll('[data-purchase-item]').length === 1) {
      toast('warning', 'A purchase needs at least one item.');
      return;
    }
    remove.closest('[data-purchase-item]').remove();
  });
})();
