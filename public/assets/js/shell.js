/* Shared shell behaviour: sidebar groups, collapse, mobile menu, account menu, branch switcher and
   items whose page does not exist yet. It holds no data. */
(() => {
  const ui = window.PharmaCareComponents;
  const shell = document.getElementById('appShell');
  const sidebar = document.getElementById('appSidebar');
  const overlay = document.getElementById('sidebarOverlay');

  function openMobileSidebar() {
    sidebar.classList.add('is-mobile-open');
    overlay.classList.add('is-visible');
    document.body.classList.add('sidebar-open');
  }

  function closeMobileSidebar() {
    sidebar.classList.remove('is-mobile-open');
    overlay.classList.remove('is-visible');
    document.body.classList.remove('sidebar-open');
  }

  function setCollapseButton(button, collapsed) {
    button.setAttribute('aria-pressed', String(collapsed));
    button.setAttribute('aria-label', collapsed ? 'Expand navigation' : 'Collapse navigation');
    button.innerHTML = `<i data-lucide="${collapsed ? 'panel-left-open' : 'panel-left-close'}" aria-hidden="true"></i>`;
    ui.refreshIcons(button);
  }

  function closeAccountMenu() {
    document.getElementById('accountDropdown')?.classList.remove('is-open');
    document.getElementById('accountTrigger')?.setAttribute('aria-expanded', 'false');
  }

  document.querySelectorAll('[data-group]').forEach(button => button.addEventListener('click', () => {
    // In the compact desktop state, open the sidebar so the child items are reachable.
    if (shell.classList.contains('sidebar-collapsed') && window.innerWidth >= 992) {
      shell.classList.remove('sidebar-collapsed');
      setCollapseButton(document.getElementById('desktopSidebarToggle'), false);
    }
    const hasActiveChild = button.nextElementSibling?.querySelector('.nav-link-item.active');
    const isOpen = button.getAttribute('aria-expanded') === 'true';
    if (hasActiveChild && isOpen) return;
    button.setAttribute('aria-expanded', String(!isOpen));
    button.nextElementSibling?.classList.toggle('is-open', !isOpen);
  }));

  document.getElementById('sidebarClose')?.addEventListener('click', closeMobileSidebar);
  document.getElementById('mobileMenuToggle')?.addEventListener('click', openMobileSidebar);
  overlay?.addEventListener('click', closeMobileSidebar);

  const collapseButton = document.getElementById('desktopSidebarToggle');
  collapseButton?.addEventListener('click', () => setCollapseButton(collapseButton, shell.classList.toggle('sidebar-collapsed')));

  document.getElementById('accountTrigger')?.addEventListener('click', () => {
    const open = document.getElementById('accountDropdown').classList.toggle('is-open');
    document.getElementById('accountTrigger').setAttribute('aria-expanded', String(open));
  });
  document.addEventListener('click', event => { if (!event.target.closest('.account-menu')) closeAccountMenu(); });
  document.addEventListener('keydown', event => { if (event.key === 'Escape') { closeMobileSidebar(); closeAccountMenu(); } });

  // Pages that do not exist yet: keep the item, say so.
  document.querySelectorAll('[data-unavailable]').forEach(item => item.addEventListener('click', () => {
    closeAccountMenu();
    ui.showToast('info', `${item.dataset.unavailable} is not available yet.`);
  }));

  document.getElementById('activeBranch')?.addEventListener('change', event => event.target.form.submit());

  document.getElementById('logoutButton')?.addEventListener('click', () => {
    closeAccountMenu();
    ui.confirmAction({
      title: 'Leave the workspace?',
      message: 'You will return to the sign-in screen.',
      confirmLabel: 'Log Out',
      onConfirm: () => document.getElementById('logoutForm').submit()
    });
  });

  ui.refreshIcons();
})();
