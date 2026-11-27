/* Shared UI primitives: toast, modal and confirmation dialog foundations. */
window.PharmaCareComponents = (() => {
  const toastMeta = {
    success: { title: 'Success', icon: 'circle-check' },
    error: { title: 'Something went wrong', icon: 'circle-x' },
    warning: { title: 'Attention needed', icon: 'triangle-alert' },
    info: { title: 'Information', icon: 'info' }
  };

  // Bootstrap ignores hide() during its show transition; close once the modal is ready.
  const appModalElement = document.getElementById('appModal');
  if (appModalElement && window.bootstrap?.Modal) {
    const appModal = window.bootstrap.Modal.getOrCreateInstance(appModalElement);
    const hideAppModal = appModal.hide.bind(appModal);
    let closeAfterShow = false;
    appModal.hide = () => {
      if (appModal._isShown && appModal._isTransitioning) {
        if (!closeAfterShow) {
          closeAfterShow = true;
          appModalElement.addEventListener('shown.bs.modal', () => {
            closeAfterShow = false;
            hideAppModal();
          }, { once: true });
        }
        return;
      }
      hideAppModal();
    };
  }

  function refreshIcons(scope = document) {
    if (window.lucide) window.lucide.createIcons({ attrs: { 'stroke-width': 1.9 }, root: scope });
  }

  function showToast(type = 'info', message = '', title) {
    const stack = document.getElementById('toastStack');
    const meta = toastMeta[type] || toastMeta.info;
    const toast = document.createElement('div');
    toast.className = `app-toast ${type}`;
    toast.setAttribute('role', 'status');
    toast.innerHTML = `<i data-lucide="${meta.icon}" aria-hidden="true"></i><div class="app-toast-copy"><strong>${title || meta.title}</strong><span></span></div><button class="app-toast-close" type="button" aria-label="Dismiss notification"><i data-lucide="x" aria-hidden="true"></i></button>`;
    toast.querySelector('.app-toast-copy span').textContent = message;
    const dismiss = () => {
      if (toast.dataset.dismissed) return;
      toast.dataset.dismissed = 'true';
      toast.classList.add('is-leaving');
      window.setTimeout(() => toast.remove(), 190);
    };
    toast.querySelector('.app-toast-close').addEventListener('click', dismiss);
    stack.append(toast);
    refreshIcons(toast);
    window.setTimeout(dismiss, 4500);
  }

  function showModal({ title = 'Information', body = '', actionLabel, onAction } = {}) {
    const modalElement = document.getElementById('appModal');
    document.getElementById('appModalTitle').textContent = title;
    document.getElementById('appModalBody').textContent = body;
    const footer = document.getElementById('appModalFooter');
    footer.replaceChildren();
    const close = document.createElement('button');
    close.type = 'button'; close.className = 'btn btn-secondary'; close.dataset.bsDismiss = 'modal'; close.textContent = 'Close';
    footer.append(close);
    if (actionLabel && typeof onAction === 'function') {
      const action = document.createElement('button');
      action.type = 'button'; action.className = 'btn btn-primary'; action.textContent = actionLabel;
      action.addEventListener('click', () => { onAction(); window.bootstrap.Modal.getInstance(modalElement).hide(); });
      footer.append(action);
    }
    window.bootstrap.Modal.getOrCreateInstance(modalElement).show();
  }

  function confirmAction({ title = 'Confirm action', message = '', confirmLabel = 'Confirm', onConfirm } = {}) {
    const modalElement = document.getElementById('confirmModal');
    document.getElementById('confirmModalTitle').textContent = title;
    document.getElementById('confirmModalText').textContent = message;
    const action = document.getElementById('confirmModalAction');
    action.textContent = confirmLabel;
    action.replaceWith(action.cloneNode(true));
    const replacement = document.getElementById('confirmModalAction');
    replacement.addEventListener('click', () => { if (typeof onConfirm === 'function') onConfirm(); window.bootstrap.Modal.getInstance(modalElement).hide(); }, { once: true });
    window.bootstrap.Modal.getOrCreateInstance(modalElement).show();
  }

  return { refreshIcons, showToast, showModal, confirmAction };
})();
