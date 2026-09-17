/* Public authentication UI simulation. Replace with Laravel-authenticated flows later. */
(() => {
  const { PharmaCareState: state, PharmaCareComponents: ui } = window;

  function setFieldError(input, message) {
    input.classList.toggle('is-invalid', Boolean(message));
    const feedback = document.getElementById(`${input.id}Error`);
    if (feedback) {
      feedback.textContent = message || '';
      feedback.classList.toggle('d-block', Boolean(message));
    }
  }

  function validIdentity(input) {
    if (!input.value.trim()) return 'Enter your email address or username.';
    return '';
  }

  function clearLoginError() {
    const message = document.getElementById('loginError');
    if (message) { message.classList.add('d-none'); message.replaceChildren(); }
  }

  function setLoading(button, loading, label, icon) {
    button.disabled = loading;
    button.innerHTML = loading ? '<span class="spinner-border spinner-border-sm" aria-hidden="true"></span><span>Signing in...</span>' : `<span>${label}</span><i data-lucide="${icon}" aria-hidden="true"></i>`;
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

  function bindLoginForm() {
    const form = document.getElementById('loginForm');
    if (!form) return;
    const email = document.getElementById('loginEmail');
    const password = document.getElementById('loginPassword');
    const submit = document.getElementById('loginSubmit');
    [email, password].forEach(input => input.addEventListener('input', () => { setFieldError(input, ''); clearLoginError(); }));
    form.addEventListener('submit', event => {
      event.preventDefault();
      const emailError = validIdentity(email);
      const passwordError = password.value ? '' : 'Enter your password.';
      setFieldError(email, emailError); setFieldError(password, passwordError); clearLoginError();
      if (emailError || passwordError) return;
      setLoading(submit, true, 'Sign In', 'arrow-right');
      const identity = email.value.trim().toLowerCase();
      const user = state.mockUsers.find(candidate => candidate.status === 'Active'
        && (candidate.email.toLowerCase() === identity || candidate.username.toLowerCase() === identity)
        && candidate.password === password.value);
      window.setTimeout(() => {
        if (!user) {
          setLoading(submit, false, 'Sign In', 'arrow-right');
          const error = document.getElementById('loginError');
          error.innerHTML = '<i data-lucide="circle-x" aria-hidden="true"></i><span>The email or password you entered is incorrect.</span>';
          error.classList.remove('d-none'); ui.refreshIcons(error); password.focus({ preventScroll: true }); return;
        }
        user.lastLoginAt = new Date().toISOString();
        state.persist();
        sessionStorage.setItem('pharmacare-demo-user-id', String(user.id));
        sessionStorage.setItem('pharmacare-demo-role', state.getUserRole(user)?.code || '');
        sessionStorage.setItem('pharmacare-auth-notice', `Welcome back, ${user.name}.`);
        window.location.href = 'index.html';
      }, 650);
    });
  }

  function bindForgotPasswordForm() {
    const form = document.getElementById('forgotPasswordForm');
    if (!form) return;
    const email = document.getElementById('resetEmail');
    const submit = document.getElementById('resetSubmit');
    email.addEventListener('input', () => setFieldError(email, ''));
    form.addEventListener('submit', event => {
      event.preventDefault();
      const error = validIdentity(email); setFieldError(email, error); if (error) return;
      submit.disabled = true; submit.innerHTML = '<span class="spinner-border spinner-border-sm" aria-hidden="true"></span><span>Sending...</span>';
      window.setTimeout(() => { form.classList.add('d-none'); document.getElementById('resetSuccess').classList.remove('d-none'); ui.refreshIcons(document.getElementById('resetSuccess')); ui.showToast('success', 'Password reset instructions have been sent.'); }, 600);
    });
  }

  document.addEventListener('DOMContentLoaded', () => { const branding = state.mockSettings || {}; document.querySelectorAll('[data-pharmacy-brand]').forEach(node => { node.textContent = branding.pharmacyName || 'PharmaCare'; }); document.querySelectorAll('[data-pharmacy-logo]').forEach(node => { if (branding.logoPath) node.innerHTML = `<img class="auth-custom-logo" src="${branding.logoPath}" alt="${branding.pharmacyName || 'Pharmacy'} logo">`; }); ui.refreshIcons(); bindPasswordToggle(); bindLoginForm(); bindForgotPasswordForm(); });
})();
