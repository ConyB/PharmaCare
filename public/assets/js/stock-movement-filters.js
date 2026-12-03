/* Date-range filters (Stock Movements, L11A; Sales History, L12; Receipts, L13). Choosing a From or To date switches the Date select
   (marked data-date-preset) to "Custom Range" and submits the form, as the frozen screens do. Everything else is the
   shared filter bar (forms.js). */
(() => {
  document.querySelectorAll('[data-custom-range]').forEach((input) => {
    input.addEventListener('change', () => {
      const preset = input.form.querySelector('[data-date-preset]');
      if (preset) preset.value = 'custom';
      input.form.submit();
    });
  });
})();
