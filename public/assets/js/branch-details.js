/* Branches page helpers: the Branch Details modal and the "blocked" deactivate button.
   Details data comes from the server-rendered row (data-branch-details); text is set with textContent, never as HTML.
   The server enforces every rule; nothing here decides anything. */
(() => {
  const ui = window.PharmaCareComponents;
  const bootstrap = window.bootstrap;
  const modal = document.getElementById('branch-details');
  if (!modal) return;

  const slot = key => modal.querySelector(`[data-detail="${key}"]`);
  const text = (key, value) => { slot(key).textContent = value || '—'; };

  function badge(label, tone) {
    const node = document.createElement('span');
    node.className = `badge-status ${tone}`;
    node.textContent = label;
    return node;
  }

  function fill(branch) {
    text('name', branch.name);
    const code = document.createElement('span');
    code.className = 'reference';
    code.textContent = branch.code;
    slot('code').replaceChildren(code);
    slot('type').replaceChildren(branch.is_main ? badge('Main Branch', 'info') : document.createTextNode('Branch'));
    slot('status').replaceChildren(badge(branch.status, branch.status === 'Active' ? 'success' : 'neutral'));
    text('phone', branch.phone);
    text('email', branch.email);
    text('address', branch.address);
    text('assigned_users', String(branch.assigned_users));
    text('created', branch.created);
    text('updated', branch.updated);
    modal.dataset.branchId = branch.id;
  }

  document.addEventListener('click', event => {
    const view = event.target.closest('[data-branch-details]');
    if (view) {
      let branch;
      try { branch = JSON.parse(view.dataset.branchDetails); } catch (error) { return; }
      fill(branch);
      bootstrap.Modal.getOrCreateInstance(modal).show();
      return;
    }

    // A deactivation the server would refuse: warn at once instead of asking for confirmation.
    const blocked = event.target.closest('[data-blocked-message]');
    if (blocked) ui.showToast('warning', blocked.dataset.blockedMessage);
  });

  // Edit Branch: close Details, then press that row's own Edit button, so forms.js opens the edit modal as usual.
  modal.querySelector('[data-branch-detail-edit]').addEventListener('click', () => {
    const id = modal.dataset.branchId;
    modal.addEventListener('hidden.bs.modal', () => {
      document.querySelector(`[data-modal-open="branch-edit"][data-record-id="${CSS.escape(id)}"]`)?.click();
    }, { once: true });
    bootstrap.Modal.getOrCreateInstance(modal).hide();
  });
})();
