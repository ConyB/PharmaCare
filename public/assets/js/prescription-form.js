/* Add / Edit Prescription form helper: add and remove medicine item rows, and fill each medicine list once.
   The medicine options come from the server (window.PrescriptionMedicineOptions); text is set with textContent, never as HTML.
   Nothing here decides anything: every rule is enforced by the server, which ignores what this script does. */
(() => {
  const form = document.getElementById('prescriptionForm');
  if (!form) return;

  const list = document.getElementById('prescriptionItems');
  const template = document.getElementById('prescriptionItemTemplate');
  const options = Array.isArray(window.PrescriptionMedicineOptions) ? window.PrescriptionMedicineOptions : [];
  const maxItems = Number(form.dataset.maxItems) || 50;
  const toast = (type, message) => window.PharmaCareComponents?.showToast?.(type, message);
  const rows = () => list.querySelectorAll('[data-prescription-item]');
  let nextIndex = rows().length;

  // Fills one select with every medicine, keeping the selected one.
  function fillMedicines(select) {
    const selected = select.value;
    select.replaceChildren(new Option('Select medicine', ''));
    options.forEach(option => select.append(new Option(option.label, String(option.id))));
    select.value = selected;
    if (select.value !== selected) select.value = '';
  }

  list.querySelectorAll('[data-medicine-select]').forEach(fillMedicines);

  form.querySelector('[data-prescription-action="add-item"]')?.addEventListener('click', () => {
    if (rows().length >= maxItems) {
      toast('warning', `A prescription can have at most ${maxItems} items.`);
      return;
    }
    const row = template.content.firstElementChild.cloneNode(true);
    row.querySelectorAll('[name], [id], [for]').forEach(field => {
      ['name', 'id', 'for'].forEach(attribute => {
        if (field.hasAttribute(attribute)) field.setAttribute(attribute, field.getAttribute(attribute).replace('__INDEX__', String(nextIndex)));
      });
    });
    nextIndex += 1;
    fillMedicines(row.querySelector('[data-medicine-select]'));
    list.append(row);
    window.PharmaCareComponents?.refreshIcons?.(row);
    row.querySelector('select')?.focus();
  });

  list.addEventListener('click', event => {
    const remove = event.target.closest('[data-prescription-remove-item]');
    if (!remove) return;
    if (rows().length === 1) {
      toast('warning', 'A prescription must contain at least one medicine item.');
      return;
    }
    remove.closest('[data-prescription-item]').remove();
  });
})();
