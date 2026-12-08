/* System Settings page (L19, plan D28). This file REPLACES the frozen settings.js on the Laravel page: settings.js saved
   the prototype's mock settings in the browser, so it is not loaded here. The forms are normal server posts (the server
   checks every rule again); this file only adds the frozen page behaviour that needs the browser:
   - an error under a field clears as soon as the field is typed in or changed;
   - Save Branding first runs the frozen checks on the chosen file (none chosen; not PNG, JPEG or WEBP; over 1 MB), so a
     wrong file is refused at once instead of after a long upload. */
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

  const brand = document.getElementById('settingsBrand');
  const logoInput = document.getElementById('logoFile');
  // Remove Logo belongs to the separate form #settingsRemoveLogo (form="settingsRemoveLogo"), so its submit event is
  // fired on THAT form and never reaches this listener: removing works with no file chosen.
  brand?.addEventListener('submit', event => {
    const file = logoInput?.files[0];
    const message = !file
      ? 'Choose a logo image.'
      : (!['image/png', 'image/jpeg', 'image/webp'].includes(file.type) || file.size > 1048576) ? 'Use PNG, JPG or WEBP up to 1 MB.' : '';
    if (!message) return;   // a good file: forms.js locks the button (data-once) and the browser posts the form
    event.preventDefault();
    // forms.js's double-submit guard listens on the document and does not look at defaultPrevented: if this refused
    // submit reached it, it would mark the form as submitting and disable Save Branding for good. Stopping the event
    // here (it is on the form, before the document) keeps the button usable after a refusal.
    event.stopPropagation();
    logoInput.classList.add('is-invalid');
    const feedback = brand.querySelector('[data-error-for="logo_file"]');
    if (feedback) feedback.textContent = message;
    logoInput.focus();
  });
})();
