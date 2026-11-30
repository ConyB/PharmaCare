/* Users page helpers: the User Details modal and the "blocked" activate/deactivate buttons.
   Details data comes from the server-rendered row (data-user-details); text is set with textContent, never as HTML.
   The server enforces every rule; nothing here decides anything. */
(() => {
  const ui = window.PharmaCareComponents;
  const bootstrap = window.bootstrap;
  const modal = document.getElementById('user-details');
  if (!modal) return;

  const slot = key => modal.querySelector(`[data-detail="${key}"]`);
  const text = (key, value) => { slot(key).textContent = value || '—'; };

  function badge(label, tone) {
    const node = document.createElement('span');
    node.className = `badge-status ${tone}`;
    node.textContent = label;
    return node;
  }

  function fill(user) {
    text('name', user.name);
    text('email', user.email);
    text('phone', user.phone);
    text('username', user.username ? `@${user.username}` : '');
    slot('role').replaceChildren(badge(user.role, 'info'));
    text('branch', user.branch);
    slot('status').replaceChildren(badge(user.status, user.status === 'Active' ? 'success' : 'neutral'));
    text('created', user.created);
    text('updated', user.updated);
    modal.dataset.userId = user.id;
  }

  document.addEventListener('click', event => {
    const view = event.target.closest('[data-user-details]');
    if (view) {
      let user;
      try { user = JSON.parse(view.dataset.userDetails); } catch (error) { return; }
      fill(user);
      bootstrap.Modal.getOrCreateInstance(modal).show();
      return;
    }

    // An action the server would refuse: warn at once instead of asking for confirmation.
    const blocked = event.target.closest('[data-blocked-message]');
    if (blocked) ui.showToast('warning', blocked.dataset.blockedMessage);
  });

  // Edit User: close Details, then press that row's own Edit button, so forms.js opens the edit modal as usual.
  modal.querySelector('[data-user-detail-edit]').addEventListener('click', () => {
    const id = modal.dataset.userId;
    modal.addEventListener('hidden.bs.modal', () => {
      document.querySelector(`[data-modal-open="user-edit"][data-record-id="${CSS.escape(id)}"]`)?.click();
    }, { once: true });
    bootstrap.Modal.getOrCreateInstance(modal).hide();
  });
})();
