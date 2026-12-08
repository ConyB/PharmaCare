/* Shared shell behaviour: sidebar groups, collapse, mobile menu, account menu, branch switcher and
   items whose page does not exist yet. It holds no data. */
(() => {
  const ui = window.PharmaCareComponents;
  const shell = document.getElementById('appShell');
  const sidebar = document.getElementById('appSidebar');
  const overlay = document.getElementById('sidebarOverlay');

  // --- Sidebar scroll -------------------------------------------------------------------------------------------
  // Every page is a new page load, so the menu would start at the top each time. Like the frozen prototype
  // (renderSidebar, keepActiveSidebarItemVisible), keep its scroll position from page to page, then make sure the
  // active item is in view. Only a number is stored, and storage that is blocked is ignored.
  const nav = sidebar.querySelector('.sidebar-nav');
  const SCROLL_KEY = 'pharmacare-sidebar-scroll';
  const COMFORT = 20; // px of room kept above and below the active item, as in the prototype

  function storedScroll() {
    try {
      const value = Number(sessionStorage.getItem(SCROLL_KEY));
      return Number.isFinite(value) && value > 0 ? value : 0;
    } catch (error) { return 0; }
  }

  function storeScroll() {
    try { sessionStorage.setItem(SCROLL_KEY, String(Math.round(nav.scrollTop))); } catch (error) { /* ignored */ }
  }

  // Nothing to do in the compact desktop sidebar (the prototype does the same). The phone menu is always full width.
  function keepActiveItemVisible() {
    const active = nav?.querySelector('.nav-link-item.active');
    if (!active || (shell.classList.contains('sidebar-collapsed') && window.innerWidth >= 992)) return;

    const box = nav.getBoundingClientRect();
    if (box.height === 0) return; // not laid out
    const item = active.getBoundingClientRect();
    let top = nav.scrollTop;
    if (item.top < box.top + COMFORT) top += item.top - (box.top + COMFORT);
    else if (item.bottom > box.bottom - COMFORT) top += item.bottom - (box.bottom - COMFORT);
    // 'instant' so the page does not seem to move on load, whatever scroll-behavior the CSS asks for.
    if (top !== nav.scrollTop) nav.scrollTo({ top: Math.max(0, top), behavior: 'instant' });
  }

  if (nav) {
    nav.scrollTo({ top: storedScroll(), behavior: 'instant' });
    keepActiveItemVisible();
    nav.addEventListener('scroll', storeScroll, { passive: true });
  }

  function openMobileSidebar() {
    sidebar.classList.add('is-mobile-open');
    keepActiveItemVisible();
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
  // A menu link to the page already open (Change Password on My Profile) changes only the #hash, so no page load
  // closes the menu: close it here.
  document.querySelectorAll('#accountDropdown a').forEach(link => link.addEventListener('click', closeAccountMenu));
  document.addEventListener('keydown', event => { if (event.key === 'Escape') { closeMobileSidebar(); closeAccountMenu(); } });

  // Pages that do not exist yet: keep the item, say so. Since L19 every sidebar and account menu item is a link; what
  // still uses data-unavailable is the shared fallback of the sidebar item and the dashboard components (an item or
  // action given no route), kept for future pages.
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
