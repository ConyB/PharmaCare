/* The Add / Edit User modals: the Branch field follows the Role, the password can be shown or hidden, and your own
   password cannot be typed here. The server enforces every rule; nothing here decides anything. */
(() => {
  const ui = window.PharmaCareComponents;
  const modals = [...document.querySelectorAll('#user-add, #user-edit')];
  if (!modals.length) return;

  // An Administrator is organization-wide: the Branch field is hidden and cleared for that role.
  function syncBranch(modal) {
    const role = modal.querySelector('[name="role"]');
    const wrap = modal.querySelector('[data-branch-field]');
    const branch = modal.querySelector('[name="branch_id"]');
    if (!role || !wrap || !branch) return;
    const staff = role.value !== 'ADMIN';
    wrap.classList.toggle('d-none', !staff);
    if (!staff) branch.value = '';
  }

  function resetPassword(modal) {
    const input = modal.querySelector('[name="password"]');
    const button = modal.querySelector('[data-user-password-toggle]');
    if (!input || !button) return;
    input.type = 'password';
    button.setAttribute('aria-label', 'Show password');
    button.innerHTML = '<i data-lucide="eye" aria-hidden="true"></i>';
    ui.refreshIcons(button);
  }

  // Your own password is changed from Profile, so on your own Edit the field is turned off (the server refuses it anyway).
  function syncSelf(modal) {
    const fields = modal.querySelector('[data-user-fields]');
    const record = modal.querySelector('[name="_record"]');
    const input = modal.querySelector('[name="password"]');
    const button = modal.querySelector('[data-user-password-toggle]');
    if (!fields || !record || !input) return;
    const self = record.value !== '' && record.value === fields.dataset.selfId;
    input.disabled = self;
    button.disabled = self;
    modal.querySelector('[data-password-help]').hidden = self;
    modal.querySelector('[data-password-self]').hidden = !self;
  }

  modals.forEach(modal => {
    const prepare = () => { syncBranch(modal); resetPassword(modal); syncSelf(modal); };
    modal.addEventListener('show.bs.modal', prepare);
    // A modal reopened after a failed save is already being shown by forms.js, before this script could listen.
    if (modal.hasAttribute('data-reopen')) prepare();
    modal.querySelector('[name="role"]')?.addEventListener('change', () => syncBranch(modal));
    modal.querySelector('[data-user-password-toggle]')?.addEventListener('click', event => {
      const input = modal.querySelector('[name="password"]');
      const visible = input.type === 'password';
      input.type = visible ? 'text' : 'password';
      event.currentTarget.setAttribute('aria-label', visible ? 'Hide password' : 'Show password');
      event.currentTarget.innerHTML = `<i data-lucide="${visible ? 'eye-off' : 'eye'}" aria-hidden="true"></i>`;
      ui.refreshIcons(event.currentTarget);
    });
  });
})();
