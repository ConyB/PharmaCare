/* My Profile page (L18, plan D27). This file REPLACES the frozen profile.js on the Laravel page: profile.js worked on
   the prototype's mock users, so it is not loaded here. Both forms are normal server posts; this file only adds the
   frozen page behaviour that needs the browser (profile.js bind() and focusSecurity()):
   - an error under a field clears as soon as the field is typed in;
   - the show/hide buttons of the three password fields, with their frozen labels;
   - opening the page at #profileSecurity (the account menu's Change Password) scrolls to Security and focuses Current
     Password, or the first password field with an error after a failed change. Clicking Change Password while already
     on this page changes only the #profileSecurity part of the address, which reloads nothing: hashchange does the same.
   It never reads or stores a password value. */
(() => {
  const ui = window.PharmaCareComponents;

  ['profileInformationForm', 'profilePasswordForm'].forEach(formId => {
    const form = document.getElementById(formId);
    form?.querySelectorAll('input:not([type="hidden"])').forEach(input => input.addEventListener('input', () => {
      input.classList.remove('is-invalid');
      const feedback = form.querySelector(`[data-error-for="${input.name}"]`);
      if (feedback) feedback.textContent = '';
    }));
  });

  document.querySelectorAll('[data-password-toggle]').forEach(button => button.addEventListener('click', () => {
    const input = document.getElementById(button.dataset.passwordToggle);
    if (!input) return;
    const reveal = input.type === 'password';
    input.type = reveal ? 'text' : 'password';
    const label = `${reveal ? 'Hide' : 'Show'} ${button.dataset.toggleName}`;
    button.setAttribute('aria-label', label);
    button.title = label;
    button.innerHTML = `<i data-lucide="${reveal ? 'eye-off' : 'eye'}" aria-hidden="true"></i>`;
    ui.refreshIcons(button);
    input.focus({ preventScroll: true });
  }));

  function focusSecurity(behavior) {
    const section = document.getElementById('profileSecurity');
    if (!section) return;
    section.scrollIntoView({ behavior, block: 'start' });
    const target = section.querySelector('input.is-invalid') || document.getElementById('currentPassword');
    window.setTimeout(() => target?.focus({ preventScroll: true }), behavior === 'smooth' ? 250 : 0);
  }

  // On a fresh load the browser applies the #fragment itself after the first render, and Chromium then CLEARS the focus
  // because the section is not focusable: focus only after load and one frame, so ours comes last.
  if (window.location.hash === '#profileSecurity') {
    window.addEventListener('load', () => window.requestAnimationFrame(() => window.setTimeout(() => focusSecurity('auto'), 0)), { once: true });
  }
  window.addEventListener('hashchange', () => { if (window.location.hash === '#profileSecurity') focusSecurity('smooth'); });
  // The address already ends in #profileSecurity (for example after a failed change): the click changes nothing, so no
  // hashchange event comes.
  document.addEventListener('click', event => {
    const link = event.target.closest('a[href$="#profileSecurity"]');
    if (link && window.location.hash === '#profileSecurity' && new URL(link.href).pathname === window.location.pathname) focusSecurity('smooth');
  });
})();
