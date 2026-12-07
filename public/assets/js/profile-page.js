/* My Profile page (L18, plan D27). This file REPLACES the frozen profile.js on the Laravel page: profile.js worked on
   the prototype's mock users, so it is not loaded here. The forms are normal server posts; this file only adds the
   frozen page behaviour that needs the browser:
   - an error under a field clears as soon as the field is typed in (profile.js bind()). */
(() => {
  ['profileInformationForm'].forEach(formId => {
    const form = document.getElementById(formId);
    form?.querySelectorAll('input:not([type="hidden"])').forEach(input => input.addEventListener('input', () => {
      input.classList.remove('is-invalid');
      const feedback = form.querySelector(`[data-error-for="${input.name}"]`);
      if (feedback) feedback.textContent = '';
    }));
  });
})();
