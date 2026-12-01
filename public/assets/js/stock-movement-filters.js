/* Stock Movements filters (L11A). Choosing a From or To date switches the Date select to "Custom Range" and submits the
   form, as the frozen screen does. Everything else is the shared filter bar (forms.js). */
(() => {
  document.querySelectorAll('[data-custom-range]').forEach((input) => {
    input.addEventListener('change', () => {
      const preset = input.form.querySelector('#movementDate');
      if (preset) preset.value = 'custom';
      input.form.submit();
    });
  });
})();
