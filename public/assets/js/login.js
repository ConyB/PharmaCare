/* Sign-in pages: password show/hide, inline required-field checks and a loading state.
   The server does the real check; this file holds no data. */
(() => {
  const ui = window.PharmaCareComponents;

  function setFieldError(input, message) {
    input.classList.toggle('is-invalid', Boolean(message));
    const feedback = document.getElementById(`${input.id}Error`);
    if (!feedback) return;
    feedback.textContent = message || '';
    feedback.classList.toggle('d-block', Boolean(message));
  }

  function clearLoginError() {
    const message = document.getElementById('loginError');
    if (message) { message.classList.add('d-none'); message.replaceChildren(); }
  }

  function setLoading(button, loading, label, icon) {
    button.disabled = loading;
    button.innerHTML = loading
      ? '<span class="spinner-border spinner-border-sm" aria-hidden="true"></span><span>Please wait...</span>'
      : `<span>${label}</span><i data-lucide="${icon}" aria-hidden="true"></i>`;
    ui.refreshIcons(button);
  }

  function bindPasswordToggle() {
    const input = document.getElementById('loginPassword');
    const button = document.getElementById('passwordToggle');
    if (!input || !button) return;
    button.addEventListener('click', () => {
      const revealing = input.type === 'password';
      input.type = revealing ? 'text' : 'password';
      button.setAttribute('aria-label', revealing ? 'Hide password' : 'Show password');
      button.title = revealing ? 'Hide password' : 'Show password';
      button.innerHTML = `<i data-lucide="${revealing ? 'eye-off' : 'eye'}" aria-hidden="true"></i>`;
      ui.refreshIcons(button);
      input.focus({ preventScroll: true });
    });
  }

  function bindForm(formId, fields, submitId, label, icon) {
    const form = document.getElementById(formId);
    if (!form) return;
    const submit = document.getElementById(submitId);
    fields.forEach(({ id }) => document.getElementById(id).addEventListener('input', event => { setFieldError(event.target, ''); clearLoginError(); }));
    form.addEventListener('submit', event => {
      let invalid = false;
      fields.forEach(({ id, message }) => {
        const input = document.getElementById(id);
        const empty = !input.value.trim();
        setFieldError(input, empty ? message : '');
        invalid = invalid || empty;
      });
      if (invalid) { event.preventDefault(); return; }
      setLoading(submit, true, label, icon);
    });
    // Coming back with the Back button must not leave the button stuck.
    window.addEventListener('pageshow', () => setLoading(submit, false, label, icon));
  }

  bindPasswordToggle();
  bindForm('loginForm', [
    { id: 'loginEmail', message: 'Enter your email address or username.' },
    { id: 'loginPassword', message: 'Enter your password.' }
  ], 'loginSubmit', 'Sign In', 'arrow-right');
  bindForm('forgotPasswordForm', [
    { id: 'resetEmail', message: 'Enter your email address or username.' }
  ], 'resetSubmit', 'Continue', 'arrow-right');
  ui.refreshIcons();
})();
