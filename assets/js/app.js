/* Application shell rendering and accessible navigation behavior. */
(() => {
  const { PharmaCareState: state, PharmaCareComponents: ui } = window;
  const allRoles = ['ADMIN', 'PHARMACIST', 'CASHIER'];
  const navigation = [
    { id: 'dashboard', label: 'Dashboard', icon: 'layout-dashboard', roles: allRoles },
    { section: 'Operations', id: 'inventory', label: 'Inventory', icon: 'package', roles: allRoles, children: [
      { id: 'medicines', label: 'Medicines', icon: 'pill', roles: allRoles }, { id: 'categories', label: 'Categories', icon: 'tags', roles: ['ADMIN', 'PHARMACIST'] },
      { id: 'stock', label: 'Current Stock', icon: 'boxes', roles: allRoles }, { id: 'movements', label: 'Stock Movements', icon: 'arrow-left-right', roles: ['ADMIN', 'PHARMACIST'] }
    ]},
    { id: 'procurement', label: 'Procurement', icon: 'shopping-cart', roles: ['ADMIN', 'PHARMACIST'], children: [
      { id: 'suppliers', label: 'Suppliers', icon: 'truck', roles: ['ADMIN', 'PHARMACIST'] }, { id: 'purchases', label: 'Purchases', icon: 'clipboard-list', roles: ['ADMIN', 'PHARMACIST'] }
    ]},
    { id: 'sales', label: 'Sales', icon: 'receipt-text', roles: allRoles, children: [
      { id: 'pos', label: 'Point of Sale', icon: 'monitor-smartphone', roles: allRoles }, { id: 'sales-history', label: 'Sales History', icon: 'history', roles: allRoles }, { id: 'receipts', label: 'Receipts', icon: 'receipt', roles: allRoles }
    ]},
    { id: 'pharmacy', label: 'Pharmacy', icon: 'cross', roles: ['ADMIN', 'PHARMACIST'], children: [{ id: 'prescriptions', label: 'Prescriptions', icon: 'file-text', roles: ['ADMIN', 'PHARMACIST'] }] },
    { id: 'customers', label: 'Customers', icon: 'users-round', roles: allRoles },
    { id: 'alerts', label: 'Alerts', icon: 'bell-ring', roles: allRoles, children: [
      { id: 'low-stock', label: 'Low Stock', icon: 'package-minus', roles: allRoles }, { id: 'expiry-alerts', label: 'Expiry Alerts', icon: 'calendar-clock', roles: allRoles }
    ]},
    { section: 'Management', id: 'reports', label: 'Reports', icon: 'chart-no-axes-combined', roles: allRoles },
    { id: 'administration', label: 'Administration', icon: 'shield-check', roles: ['ADMIN'], children: [{ id: 'branches', label: 'Branches', icon: 'building-2', roles: ['ADMIN'] }, { id: 'users', label: 'Users', icon: 'user-cog', roles: ['ADMIN'] }] },
    { section: 'Account', id: 'profile', label: 'Profile', icon: 'circle-user-round', roles: allRoles },
    { id: 'settings', label: 'System Settings', icon: 'settings', roles: ['ADMIN'] }
  ];
  const labels = Object.fromEntries(flattenNavigation(navigation).map(item => [item.id, item.label]));
  const esc = value => String(value ?? '').replace(/[&<>'"]/g, char => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', "'": '&#39;', '"': '&quot;' }[char]));
  const browserTitleLabels = {
    'low-stock': 'Low Stock Alerts',
    profile: 'My Profile',
    users: 'Users & Staff'
  };
  let activeId = 'dashboard';
  let activeMedicineId = null;
  let activeStockId = null;
  let activeBatchId = null;
  let activePurchaseId = null;
  let activeSaleId = null;
  let activeCustomerId = null;
  let activePrescriptionId = null;
  const expandedGroups = new Set(['inventory', 'procurement', 'sales', 'pharmacy', 'alerts', 'administration']);
  let sidebarScrollTop = 0;

  function routeHash() {
    const recordId = activeId.startsWith('medicine-') ? activeMedicineId
      : activeId === 'stock-details' ? activeStockId
      : activeId === 'batch-details' ? activeBatchId
      : activeId.startsWith('purchase-') ? activePurchaseId
      : activeId.startsWith('customer-') ? activeCustomerId
      : activeId.startsWith('prescription-') ? activePrescriptionId
      : activeId.startsWith('sale-') ? activeSaleId : null;
    return `#${activeId}${recordId ? `/${recordId}` : ''}`;
  }
  function syncRouteHash() {
    const next = routeHash();
    if (window.location.hash !== next) window.history.replaceState(null, '', next);
  }
  function restoreRouteFromHash() {
    activeId = 'dashboard';
    activeMedicineId = null;
    activeStockId = null;
    activeBatchId = null;
    activePurchaseId = null;
    activeSaleId = null;
    activeCustomerId = null;
    activePrescriptionId = null;
    const [requested = 'dashboard', rawId] = window.location.hash.replace(/^#/, '').split('/');
    const recordId = Number(rawId) || null;
    const base = requested.startsWith('medicine-') ? 'medicines'
      : ['stock-details', 'batch-details'].includes(requested) ? 'stock'
      : requested.startsWith('purchase-') ? 'purchases'
      : requested.startsWith('customer-') ? 'customers'
      : requested.startsWith('prescription-') ? 'prescriptions'
      : requested.startsWith('sale-') ? (requested === 'sale-receipt' ? 'receipts' : 'sales-history') : requested;
    const destination = flattenNavigation(navigation).find(item => item.id === base);
    if (!destination || !visible(destination)) return false;
    if ((requested.startsWith('medicine-') && ['create', 'edit'].some(route => requested === `medicine-${route}`) && state.currentRole === 'CASHIER')
      || (requested.startsWith('purchase-') && !['ADMIN', 'PHARMACIST'].includes(state.currentRole))
      || (['purchase-create', 'purchase-edit'].includes(requested) && state.currentRole !== 'ADMIN')
      || (requested.startsWith('prescription-') && !['ADMIN', 'PHARMACIST'].includes(state.currentRole))) return false;
    activeId = requested;
    if (requested.startsWith('medicine-')) activeMedicineId = recordId;
    if (requested === 'stock-details') activeStockId = recordId;
    if (requested === 'batch-details') {
      const batch = state.mockBatches.find(item => item.id === recordId && state.isRecordInActiveBranch(item));
      if (!batch) { activeId = 'stock'; return false; }
      activeBatchId = batch.id;
      activeStockId = batch.medicineId;
    }
    if (requested.startsWith('purchase-')) activePurchaseId = recordId;
    if (requested.startsWith('customer-')) activeCustomerId = recordId;
    if (requested.startsWith('prescription-')) activePrescriptionId = recordId;
    if (requested.startsWith('sale-')) activeSaleId = recordId;
    const parent = navigation.find(item => item.children?.some(child => child.id === base));
    if (parent) expandedGroups.add(parent.id);
    return true;
  }

  function flattenNavigation(items) { return items.flatMap(item => item.children ? [item, ...flattenNavigation(item.children)] : [item]); }
  function visible(item) { return item.roles.includes(state.currentRole); }
  function isActive(id) { return activeId === id || (id === 'medicines' && activeId.startsWith('medicine-')) || (id === 'stock' && ['stock-details', 'batch-details'].includes(activeId)) || (id === 'purchases' && activeId.startsWith('purchase-')) || (id === 'customers' && activeId.startsWith('customer-')) || (id === 'prescriptions' && activeId.startsWith('prescription-')) || (id === 'sales-history' && activeId === 'sale-details') || (id === 'receipts' && activeId === 'sale-receipt'); }
  function renderNavigationItems(items) {
    return items.filter(visible).map(item => {
      if (!item.children) return `<button type="button" class="nav-link-item ${isActive(item.id) ? 'active' : ''}" data-page="${item.id}" title="${item.label}"><i data-lucide="${item.icon}" aria-hidden="true"></i><span class="nav-link-label">${item.label}</span></button>`;
      const children = item.children.filter(visible);
      if (!children.length) return '';
      const opened = expandedGroups.has(item.id) || children.some(child => child.id === activeId);
      return `<div class="nav-group"><button type="button" class="nav-group-toggle" data-group="${item.id}" aria-expanded="${opened}" title="${item.label}"><i data-lucide="${item.icon}" aria-hidden="true"></i><span class="nav-link-label">${item.label}</span><i data-lucide="chevron-down" class="nav-chevron" aria-hidden="true"></i></button><div class="nav-submenu ${opened ? 'is-open' : ''}"><div><div class="nav-submenu-inner">${renderNavigationItems(children)}</div></div></div></div>`;
    }).join('');
  }
  function rememberSidebarScroll(event) { sidebarScrollTop = event.currentTarget.scrollTop; }
  function setSidebarScrollPosition(container, top, behavior = 'auto') {
    const target = Math.max(0, top);
    if (typeof container.scrollTo === 'function') container.scrollTo({ top: target, behavior });
    else container.scrollTop = target;
  }
  function keepActiveSidebarItemVisible(behavior = 'smooth') {
    const shell = document.getElementById('appShell');
    const sidebar = document.getElementById('appSidebar');
    const navigationContainer = sidebar?.querySelector('.sidebar-nav');
    const activeItem = navigationContainer?.querySelector('.nav-link-item.active');
    if (!navigationContainer || !activeItem || shell?.classList.contains('sidebar-collapsed')) return;

    const containerRect = navigationContainer.getBoundingClientRect();
    const itemRect = activeItem.getBoundingClientRect();
    const comfortOffset = 20;
    const visibleTop = containerRect.top + comfortOffset;
    const visibleBottom = containerRect.bottom - comfortOffset;
    let targetTop = navigationContainer.scrollTop;
    if (itemRect.top < visibleTop) targetTop += itemRect.top - visibleTop;
    else if (itemRect.bottom > visibleBottom) targetTop += itemRect.bottom - visibleBottom;

    if (targetTop !== navigationContainer.scrollTop) setSidebarScrollPosition(navigationContainer, targetTop, behavior);
  }
  function scheduleActiveSidebarVisibility(behavior = 'smooth') {
    window.requestAnimationFrame(() => keepActiveSidebarItemVisible(behavior));
  }
  function renderSidebar({ scrollBehavior = 'auto' } = {}) {
    const sidebar = document.getElementById('appSidebar');
    const currentNavigation = sidebar.querySelector('.sidebar-nav');
    if (currentNavigation) sidebarScrollTop = currentNavigation.scrollTop;
    const groups = []; let buffer = [];
    navigation.filter(visible).forEach(item => { if (item.section && buffer.length) { groups.push(buffer); buffer = []; } buffer.push(item); });
    if (buffer.length) groups.push(buffer);
    const brand=state.mockSettings; sidebar.innerHTML = `<div class="sidebar-brand"><a href="#dashboard" data-page="dashboard" aria-label="${esc(brand.pharmacyName)} home" class="d-flex align-items-center gap-3 text-decoration-none text-white"><span class="brand-mark">${brand.logoPath?`<img src="${esc(brand.logoPath)}" alt="">`:'<i data-lucide="cross" aria-hidden="true"></i>'}</span><span class="brand-copy"><strong>${esc(brand.pharmacyName)}</strong><span>Management System</span></span></a><button class="sidebar-close" id="sidebarClose" type="button" aria-label="Close navigation"><i data-lucide="x" aria-hidden="true"></i></button></div><nav class="sidebar-nav">${groups.map((group, index) => `<div class="nav-section">${index && group[0].section ? `<span class="nav-section-label">${group[0].section}</span>` : ''}${renderNavigationItems(group)}</div>`).join('')}</nav>`;
    const navigationContainer = sidebar.querySelector('.sidebar-nav');
    navigationContainer.scrollTop = sidebarScrollTop;
    navigationContainer.addEventListener('scroll', rememberSidebarScroll, { passive: true });
    ui.refreshIcons(sidebar); bindSidebarEvents();
    scheduleActiveSidebarVisibility(scrollBehavior);
  }
  function renderTopbar() {
    const topbar = document.getElementById('appTopbar'); const user = state.currentUser; const branch = state.getActiveBranch();
    const branchContext = state.currentRole === 'ADMIN'
      ? `<label class="topbar-branch" for="activeBranch"><span>Branch</span><select id="activeBranch" aria-label="Active branch">${state.mockBranches.filter(item => item.status === 'Active').map(item => `<option value="${item.id}"${item.id === branch.id ? ' selected' : ''}>${item.name}</option>`).join('')}</select></label>`
      : `<div class="topbar-branch topbar-branch-readonly"><span>Branch</span><strong>${branch?.name || 'Main Branch'}</strong></div>`;
    topbar.innerHTML = `<div class="topbar-context"><button class="sidebar-toggle sidebar-toggle-mobile" id="mobileMenuToggle" type="button" aria-label="Open navigation"><i data-lucide="menu" aria-hidden="true"></i></button><button class="sidebar-toggle sidebar-toggle-desktop" id="desktopSidebarToggle" type="button" aria-label="Collapse navigation" aria-pressed="false"><i data-lucide="panel-left-close" aria-hidden="true"></i></button><div class="topbar-context-copy"><span class="topbar-context-title" id="topbarTitle">Dashboard</span><span class="topbar-context-subtitle">Pharmacy operations workspace</span></div></div><div class="account-menu"><button class="account-trigger" id="accountTrigger" type="button" aria-haspopup="true" aria-expanded="false"><span class="avatar">${user.initials}</span><span class="account-copy"><strong>${user.name}</strong><span>${user.role}</span></span><i data-lucide="chevron-down" aria-hidden="true"></i></button><div class="account-dropdown" id="accountDropdown" role="menu"><button type="button" data-account-action="profile" role="menuitem"><i data-lucide="circle-user-round" aria-hidden="true"></i>My Profile</button><button type="button" data-account-action="password" role="menuitem"><i data-lucide="key-round" aria-hidden="true"></i>Change Password</button>${state.currentRole === 'ADMIN' ? '<button type="button" data-account-action="settings" role="menuitem"><i data-lucide="settings" aria-hidden="true"></i>System Settings</button>' : ''}<hr><button type="button" class="logout-option" data-account-action="logout" role="menuitem"><i data-lucide="log-out" aria-hidden="true"></i>Logout</button></div></div>`;
    topbar.querySelector('.account-menu')?.insertAdjacentHTML('beforebegin', branchContext);
    ui.refreshIcons(topbar); bindTopbarEvents();
  }
  function placeholderContent(page) {
    return `<section class="phase-placeholder"><div class="empty-state"><span class="empty-state-icon"><i data-lucide="construction" aria-hidden="true"></i></span><h2>${labels[page]} is planned for a later phase</h2><p>The shared application shell is ready for this approved module. Its business interface has intentionally not been implemented in Phase 0.</p></div></section>`;
  }
  function dashboardContent() {
    return window.PharmaCareDashboard.render(state);
  }
  function syncBrowserTitle({ medicineRoute, purchaseRoute, customerRoute, prescriptionRoute, salesRoute, stockRoute }) {
    const pageName = medicineRoute ? 'Medicines'
      : stockRoute ? 'Current Stock'
      : purchaseRoute ? 'Purchases'
      : customerRoute ? 'Customers'
      : prescriptionRoute ? 'Prescriptions'
      : salesRoute ? (activeId === 'sale-receipt' ? 'Receipts' : 'Sales History')
      : browserTitleLabels[activeId] || labels[activeId] || 'Dashboard';
    document.title = `${pageName} | JOCINA Pharmacy`;
  }
  function renderPage() {
    const content = document.getElementById('pageContent');
    const medicineRoute = activeId.startsWith('medicine-') ? activeId.replace('medicine-', '') : null, purchaseRoute = activeId.startsWith('purchase-') ? activeId.replace('purchase-', '') : null, customerRoute = activeId.startsWith('customer-') ? activeId.replace('customer-', '') : null, prescriptionRoute = activeId.startsWith('prescription-') ? activeId.replace('prescription-', '') : null, salesRoute = activeId.startsWith('sale-') ? activeId.replace('sale-', '') : null, stockRoute = ['stock-details', 'batch-details'].includes(activeId) ? 'details' : null;
    content.innerHTML = activeId === 'dashboard' ? dashboardContent() : activeId === 'profile' ? window.PharmaCareProfile.render(state) : activeId === 'settings' ? window.PharmaCareSettings.render(state) : activeId === 'reports' ? window.PharmaCareReports.render(state) : activeId === 'branches' ? window.PharmaCareBranches.render(state) : activeId === 'users' ? window.PharmaCareUsers.render(state) : activeId === 'categories' ? window.PharmaCareCategories.render(state) : activeId === 'medicines' ? window.PharmaCareMedicines.render(state, 'index') : activeId === 'stock' ? window.PharmaCareStock.render(state, 'index') : activeId === 'movements' ? window.PharmaCareStockMovements.render(state) : activeId === 'suppliers' ? window.PharmaCareSuppliers.render(state) : activeId === 'customers' ? window.PharmaCareCustomers.render(state, 'index') : activeId === 'prescriptions' ? window.PharmaCarePrescriptions.render(state, 'index') : activeId === 'low-stock' ? window.PharmaCareAlerts.render(state, 'low-stock') : activeId === 'expiry-alerts' ? window.PharmaCareAlerts.render(state, 'expiry') : activeId === 'purchases' ? window.PharmaCarePurchases.render(state) : activeId === 'pos' ? window.PharmaCareSales.render(state, 'pos') : activeId === 'sales-history' ? window.PharmaCareSales.render(state, 'history') : activeId === 'receipts' ? window.PharmaCareSales.render(state, 'receipts') : salesRoute ? window.PharmaCareSales.render(state, salesRoute, activeSaleId) : prescriptionRoute ? window.PharmaCarePrescriptions.render(state, prescriptionRoute, activePrescriptionId) : customerRoute ? window.PharmaCareCustomers.render(state, customerRoute, activeCustomerId) : stockRoute ? window.PharmaCareStock.render(state, stockRoute, activeStockId) : medicineRoute ? window.PharmaCareMedicines.render(state, medicineRoute, activeMedicineId) : purchaseRoute ? window.PharmaCarePurchases.render(state, purchaseRoute, activePurchaseId) : placeholderContent(activeId);
    syncBrowserTitle({ medicineRoute, purchaseRoute, customerRoute, prescriptionRoute, salesRoute, stockRoute });
    document.getElementById('topbarTitle').textContent = medicineRoute ? 'Medicines' : stockRoute ? 'Current Stock' : purchaseRoute ? 'Purchases' : customerRoute ? 'Customers' : prescriptionRoute ? 'Prescriptions' : salesRoute ? 'Sales' : labels[activeId];
    ui.refreshIcons(content);
    content.querySelectorAll('[data-dashboard-page]').forEach(button => button.addEventListener('click', () => {
      const filter = button.dataset.dashboardAlertFilter;
      if (filter && button.dataset.dashboardPage === 'low-stock') window.PharmaCareAlerts.setLowStockStatusFilter(filter);
      if (filter && button.dataset.dashboardPage === 'expiry-alerts') window.PharmaCareAlerts.setExpiryStatusFilter(filter);
      activatePage(button.dataset.dashboardPage);
    }));
    if (activeId === 'categories') window.PharmaCareCategories.bind(state);
    if (activeId === 'branches') window.PharmaCareBranches.bind(state);
    if (activeId === 'users') window.PharmaCareUsers.bind(state);
    if (activeId === 'profile') window.PharmaCareProfile.bind(state);
    if (activeId === 'settings') window.PharmaCareSettings.bind(state);
    if (activeId === 'reports') window.PharmaCareReports.bind(state);
    if (activeId === 'medicines' || medicineRoute) window.PharmaCareMedicines.bind(state, medicineRoute || 'index', activeMedicineId);
    if (activeId === 'stock' || stockRoute) window.PharmaCareStock.bind(state, stockRoute || 'index', activeStockId);
    if (activeId === 'batch-details' && activeBatchId) window.requestAnimationFrame(() => window.PharmaCareBatchDetails?.open(state, activeBatchId));
    if (activeId === 'movements') window.PharmaCareStockMovements.bind(state);
    if (activeId === 'suppliers') window.PharmaCareSuppliers.bind(state);
    if (activeId === 'customers' || customerRoute) window.PharmaCareCustomers.bind(state, customerRoute || 'index', activeCustomerId);
    if (activeId === 'prescriptions' || prescriptionRoute) window.PharmaCarePrescriptions.bind(state, prescriptionRoute || 'index', activePrescriptionId);
    if (activeId === 'low-stock' || activeId === 'expiry-alerts') window.PharmaCareAlerts.bind(state, activeId === 'expiry-alerts' ? 'expiry' : 'low-stock');
    if (activeId === 'pos' || activeId === 'sales-history' || activeId === 'receipts' || salesRoute) window.PharmaCareSales.bind(state, salesRoute || (activeId === 'pos' ? 'pos' : activeId === 'sales-history' ? 'history' : 'receipts'), activeSaleId);
    if (activeId === 'purchases' || purchaseRoute) window.PharmaCarePurchases.bind(state, purchaseRoute || 'index', activePurchaseId);
  }
  function activatePage(id) {
    const destination = flattenNavigation(navigation).find(item => item.id === id);
    if (!destination || !visible(destination)) {
      activeId = 'dashboard';
      syncRouteHash(); renderSidebar(); renderPage(); closeMobileSidebar();
      ui.showToast('warning', 'You do not have access to that workspace.');
      return;
    }
    activeId = id; const parent = navigation.find(item => item.children?.some(child => child.id === id)); if (parent) expandedGroups.add(parent.id);
    if (id === 'medicines') activeMedicineId = null;
    if (id === 'purchases') activePurchaseId = null;
    if (id === 'customers') activeCustomerId = null;
    if (id === 'prescriptions') activePrescriptionId = null;
    if (id === 'pos' || id === 'sales-history' || id === 'receipts') activeSaleId = null;
    syncRouteHash(); renderSidebar({ scrollBehavior: 'smooth' }); renderPage(); closeMobileSidebar(); document.getElementById('pageContent').focus({ preventScroll: true });
  }
  function navigateMedicine(route, id) {
    if (route === 'index') return activatePage('medicines');
    if (route === 'stock') return activatePage('stock');
    if ((route === 'create' || route === 'edit') && state.currentRole === 'CASHIER') return activatePage('dashboard');
    activeId = `medicine-${route}`;
    activeMedicineId = Number(id) || null;
    expandedGroups.add('inventory');
    syncRouteHash(); renderSidebar({ scrollBehavior: 'smooth' }); renderPage(); closeMobileSidebar(); document.getElementById('pageContent').focus({ preventScroll: true });
  }
  function navigateStock(route, id) { if (route === 'index') return activatePage('stock'); activeId = 'stock-details'; activeStockId = Number(id); expandedGroups.add('inventory'); syncRouteHash(); renderSidebar({ scrollBehavior: 'smooth' }); renderPage(); closeMobileSidebar(); }
  function navigatePurchase(route, id) { if (route === 'index') return activatePage('purchases'); if (!['ADMIN', 'PHARMACIST'].includes(state.currentRole)) return activatePage('dashboard'); if ((route === 'create' || route === 'edit') && state.currentRole !== 'ADMIN') return activatePage('purchases'); activeId = `purchase-${route}`; activePurchaseId = Number(id) || null; expandedGroups.add('procurement'); syncRouteHash(); renderSidebar({ scrollBehavior: 'smooth' }); renderPage(); closeMobileSidebar(); document.getElementById('pageContent').focus({ preventScroll: true }); }
  function navigateCustomer(route, id) { if (route === 'index') return activatePage('customers'); if (!allRoles.includes(state.currentRole)) return activatePage('dashboard'); if ((route === 'create' || route === 'edit') && !['ADMIN', 'PHARMACIST', 'CASHIER'].includes(state.currentRole)) return activatePage('customers'); activeId = `customer-${route}`; activeCustomerId = Number(id) || null; syncRouteHash(); renderSidebar({ scrollBehavior: 'smooth' }); renderPage(); closeMobileSidebar(); document.getElementById('pageContent').focus({ preventScroll: true }); }
  function navigatePrescription(route, id) { if (route === 'index') return activatePage('prescriptions'); if (!['ADMIN', 'PHARMACIST'].includes(state.currentRole)) return activatePage('dashboard'); activeId = `prescription-${route}`; activePrescriptionId = Number(id) || null; expandedGroups.add('pharmacy'); syncRouteHash(); renderSidebar({ scrollBehavior: 'smooth' }); renderPage(); closeMobileSidebar(); document.getElementById('pageContent').focus({ preventScroll: true }); }
  function navigateSales(route, id) { if (route === 'pos') return activatePage('pos'); if (route === 'history') return activatePage('sales-history'); if (route === 'receipts') return activatePage('receipts'); activeId = `sale-${route}`; activeSaleId = Number(id) || null; expandedGroups.add('sales'); syncRouteHash(); renderSidebar({ scrollBehavior: 'smooth' }); renderPage(); closeMobileSidebar(); document.getElementById('pageContent').focus({ preventScroll: true }); }
  function bindSidebarEvents() {
    document.querySelectorAll('[data-page]').forEach(button => button.addEventListener('click', event => { event.preventDefault(); activatePage(button.dataset.page); }));
    document.querySelectorAll('[data-group]').forEach(button => button.addEventListener('click', () => {
      const shell = document.getElementById('appShell');
      const group = button.dataset.group;
      // Child navigation remains reachable in the compact desktop state.
      if (shell.classList.contains('sidebar-collapsed') && window.innerWidth >= 992) {
        shell.classList.remove('sidebar-collapsed');
        const sidebarToggle = document.getElementById('desktopSidebarToggle');
        sidebarToggle.setAttribute('aria-pressed', 'false');
        sidebarToggle.setAttribute('aria-label', 'Collapse navigation');
        sidebarToggle.innerHTML = '<i data-lucide="panel-left-close" aria-hidden="true"></i>';
        ui.refreshIcons(sidebarToggle);
        scheduleActiveSidebarVisibility('auto');
      }
      const activeChild = navigation.find(item => item.id === group)?.children?.some(child => isActive(child.id));
      if (activeChild && expandedGroups.has(group)) return;
      expandedGroups.has(group) ? expandedGroups.delete(group) : expandedGroups.add(group);
      const isOpen = expandedGroups.has(group);
      button.setAttribute('aria-expanded', String(isOpen));
      button.nextElementSibling?.classList.toggle('is-open', isOpen);
    }));
    document.getElementById('sidebarClose')?.addEventListener('click', closeMobileSidebar);
  }
  function bindTopbarEvents() {
    document.getElementById('activeBranch')?.addEventListener('change', event => {
      if (!state.setActiveBranch(event.target.value)) return ui.showToast('warning', 'That branch is not available.');
      const clearedSaleDraft = window.PharmaCareSales?.resetForBranchChange?.();
      if (activeId.startsWith('purchase-')) { activeId = 'purchases'; activePurchaseId = null; }
      if (activeId.startsWith('prescription-')) { activeId = 'prescriptions'; activePrescriptionId = null; }
      if (activeId.startsWith('sale-')) { activeId = activeId === 'sale-receipt' ? 'receipts' : 'sales-history'; activeSaleId = null; }
      if (activeId === 'batch-details') { activeId = 'stock'; activeBatchId = null; activeStockId = null; }
      syncRouteHash();
      renderSidebar(); renderTopbar(); renderPage();
      if (clearedSaleDraft) ui.showToast('warning', 'The uncommitted sale was cleared when the branch changed.');
    });
    document.getElementById('mobileMenuToggle')?.addEventListener('click', openMobileSidebar);
    document.getElementById('desktopSidebarToggle')?.addEventListener('click', () => { const shell = document.getElementById('appShell'); const collapsed = shell.classList.toggle('sidebar-collapsed'); const button = document.getElementById('desktopSidebarToggle'); button.setAttribute('aria-pressed', String(collapsed)); button.setAttribute('aria-label', collapsed ? 'Expand navigation' : 'Collapse navigation'); button.innerHTML = `<i data-lucide="${collapsed ? 'panel-left-open' : 'panel-left-close'}" aria-hidden="true"></i>`; ui.refreshIcons(button); if (!collapsed) scheduleActiveSidebarVisibility('auto'); });
    document.getElementById('accountTrigger').addEventListener('click', toggleAccountMenu);
    document.querySelectorAll('[data-account-action]').forEach(button => button.addEventListener('click', () => accountAction(button.dataset.accountAction)));
  }
  function toggleAccountMenu() { const menu = document.getElementById('accountDropdown'); const trigger = document.getElementById('accountTrigger'); const open = menu.classList.toggle('is-open'); trigger.setAttribute('aria-expanded', String(open)); }
  function closeAccountMenu() { document.getElementById('accountDropdown')?.classList.remove('is-open'); document.getElementById('accountTrigger')?.setAttribute('aria-expanded', 'false'); }
  function accountAction(action) { closeAccountMenu(); if (action === 'profile' || action === 'settings') return activatePage(action); if (action === 'password') { activatePage('profile'); return window.setTimeout(() => window.PharmaCareProfile.focusSecurity(), 0); } if (action === 'logout') return ui.confirmAction({ title: 'Leave the workspace?', message: 'You will return to the public login screen. This is a frontend-only demonstration.', confirmLabel: 'Log Out', onConfirm: () => { sessionStorage.removeItem('pharmacare-demo-role'); sessionStorage.removeItem('pharmacare-demo-user-id'); window.location.href = 'login.html'; } }); }
  function openMobileSidebar() { document.getElementById('appSidebar').classList.add('is-mobile-open'); document.getElementById('sidebarOverlay').classList.add('is-visible'); document.body.classList.add('sidebar-open'); scheduleActiveSidebarVisibility('auto'); }
  function closeMobileSidebar() { document.getElementById('appSidebar').classList.remove('is-mobile-open'); document.getElementById('sidebarOverlay').classList.remove('is-visible'); document.body.classList.remove('sidebar-open'); }
  function setupGlobalEvents() { document.getElementById('sidebarOverlay').addEventListener('click', closeMobileSidebar); document.addEventListener('click', event => { if (!event.target.closest('.account-menu')) closeAccountMenu(); }); document.addEventListener('keydown', event => { if (event.key === 'Escape') { closeMobileSidebar(); closeAccountMenu(); } }); window.addEventListener('hashchange', () => { restoreRouteFromHash(); syncRouteHash(); renderSidebar(); renderPage(); closeMobileSidebar(); }); }
  function initialize() {
    if (!state.currentUser || state.currentUser.status !== 'Active' || !['ADMIN', 'PHARMACIST', 'CASHIER'].includes(state.currentRole)) { sessionStorage.removeItem('pharmacare-demo-role'); sessionStorage.removeItem('pharmacare-demo-user-id'); window.location.href = 'login.html'; return; }
    restoreRouteFromHash();
    syncRouteHash();
    renderSidebar(); renderTopbar(); renderPage(); ui.refreshIcons(); setupGlobalEvents();
    const authNotice = sessionStorage.getItem('pharmacare-auth-notice');
    if (authNotice) { sessionStorage.removeItem('pharmacare-auth-notice'); ui.showToast('success', authNotice); }
  }
  window.PharmaCareApp = { activatePage, navigateMedicine, navigateStock, navigatePurchase, navigateCustomer, navigatePrescription, navigateSales, refreshPage: renderPage, refreshTopbar: renderTopbar, refreshBrand: () => { renderSidebar(); renderTopbar(); } };
  document.addEventListener('DOMContentLoaded', initialize);
})();
