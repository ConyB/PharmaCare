/* System Settings page (L19, plan D28). This file REPLACES the frozen settings.js on the Laravel page: settings.js saved
   the prototype's mock settings in the browser, so it is not loaded here. The four forms are normal server posts (the
   server checks every rule); this file only adds the frozen page behaviour that needs the browser:
   - an error under a field clears as soon as the field is typed in or changed. */
(() => {
  ['settingsProfile', 'settingsReceipt', 'settingsInventory', 'settingsBrand'].forEach(formId => {
    const form = document.getElementById(formId);
    form?.querySelectorAll('input:not([type="hidden"]), textarea').forEach(field => {
      const clear = () => {
        field.classList.remove('is-invalid');
        const feedback = form.querySelector(`[data-error-for="${field.name}"]`);
        if (feedback) feedback.textContent = '';
      };
      field.addEventListener('input', clear);
      field.addEventListener('change', clear);
    });
  });
})();
