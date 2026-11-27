/* Self-service profile and password management using the centralized mockUsers source. */
window.PharmaCareProfile = (() => {
  let profileCommitLocked = false;
  let passwordCommitLocked = false;
  const esc = value => String(value ?? '').replace(/[&<>'"]/g, char => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', "'": '&#39;', '"': '&quot;' }[char]));
  const normalizeName = value => String(value || '').trim().replace(/\s+/g, ' ');
  const normalizeEmail = value => String(value || '').trim().toLowerCase();
  const normalizeUsername = value => String(value || '').trim();
  const initials = name => normalizeName(name).split(/\s+/).filter(Boolean).slice(0, 2).map(part => part[0]).join('').toUpperCase() || 'U';
  const phoneIsValid = value => !value || (/^[0-9+()\-\s]+$/.test(value) && value.replace(/\D/g, '').length >= 7);

  function currentUser(state) {
    return state.mockUsers.find(user => Number(user.id) === Number(state.currentUser?.id)) || null;
  }

  function field(label, value, icon) {
    return `<div class="profile-readonly-field"><span class="profile-field-icon"><i data-lucide="${icon}" aria-hidden="true"></i></span><div><span>${label}</span><strong>${esc(value)}</strong></div></div>`;
  }

  function render(state) {
    const user = currentUser(state);
    if (!user || user.status !== 'Active') return `<section class="profile-page"><div class="empty-state"><span class="empty-state-icon"><i data-lucide="shield-alert" aria-hidden="true"></i></span><h1>Profile unavailable</h1><p>Your account is no longer active. Please sign in with an active account.</p></div></section>`;
    const role = state.getUserRole(user);
    const branch = state.getBranchById(user.branchId);
    const activeBranch = state.getActiveBranch();
    const isAdmin = role?.code === 'ADMIN';
    const accessContext = isAdmin ? 'Organization-wide' : branch?.name || 'Branch assignment required';
    const contextLabel = isAdmin ? 'Access Scope' : 'Assigned Branch';
    return `<section class="profile-page" aria-labelledby="profileTitle">
      <div class="profile-heading">
        <div><nav aria-label="Breadcrumb"><ol class="breadcrumb"><li class="breadcrumb-item active" aria-current="page">My Profile</li></ol></nav><h1 id="profileTitle">My Profile</h1><p>Manage your personal information and account security.</p></div>
      </div>
      <section class="profile-hero" aria-label="Account summary">
        <span class="profile-avatar" aria-hidden="true">${esc(user.initials || initials(user.name))}</span>
        <div class="profile-hero-copy"><h2>${esc(user.name)}</h2><p>${esc(role?.name || 'User')} <span aria-hidden="true">•</span> ${esc(isAdmin ? 'Organization-wide access' : branch?.name || 'Branch access')}</p></div>
        <span class="badge-status success profile-status">Active</span>
      </section>
      <div class="profile-layout">
        <section class="profile-card profile-information-card" aria-labelledby="profileInfoTitle">
          <div class="profile-card-heading"><span class="profile-section-icon"><i data-lucide="user-round" aria-hidden="true"></i></span><div><h2 id="profileInfoTitle">Personal information</h2><p>Keep your contact and sign-in details up to date.</p></div></div>
          <form id="profileInformationForm" novalidate>
            <div class="row g-3">
              <div class="col-md-6"><label class="form-label" for="profileName">Full name <span class="required-mark">*</span></label><input class="form-control" id="profileName" name="name" maxlength="150" required value="${esc(user.name)}" autocomplete="name"><div class="invalid-feedback" data-error-for="name"></div></div>
              <div class="col-md-6"><label class="form-label" for="profileEmail">Email <span class="required-mark">*</span></label><input class="form-control" id="profileEmail" name="email" type="email" maxlength="150" required value="${esc(user.email)}" autocomplete="email"><div class="invalid-feedback" data-error-for="email"></div></div>
              <div class="col-md-6"><label class="form-label" for="profilePhone">Phone</label><input class="form-control" id="profilePhone" name="phone" maxlength="30" value="${esc(user.phone || '')}" autocomplete="tel"><div class="invalid-feedback" data-error-for="phone"></div></div>
              <div class="col-md-6"><label class="form-label" for="profileUsername">Username</label><input class="form-control" id="profileUsername" name="username" maxlength="100" value="${esc(user.username || '')}" autocomplete="username"><div class="form-text">Used to sign in when provided.</div><div class="invalid-feedback" data-error-for="username"></div></div>
            </div>
            <div class="profile-form-actions"><button class="btn btn-primary" type="submit"><i data-lucide="save" aria-hidden="true"></i>Save Changes</button></div>
          </form>
        </section>
        <aside class="profile-card profile-access-card" aria-labelledby="profileAccessTitle">
          <div class="profile-card-heading"><span class="profile-section-icon"><i data-lucide="shield-check" aria-hidden="true"></i></span><div><h2 id="profileAccessTitle">Role &amp; access</h2><p>Managed by your administrator.</p></div></div>
          <div class="profile-readonly-list">${field('Role', role?.name || 'Unknown', 'badge-check')}${field(contextLabel, accessContext, 'building-2')}${isAdmin ? field('Current Operational Branch', activeBranch?.name || 'Main Branch', 'map-pin') : ''}${field('Account Status', user.status, 'circle-check-big')}</div>
          <div class="profile-access-note"><i data-lucide="lock-keyhole" aria-hidden="true"></i><span>Role, branch assignment, and account status can only be changed through Users &amp; Staff administration.</span></div>
        </aside>
      </div>
      <section class="profile-card profile-security-card" id="profileSecurity" aria-labelledby="profileSecurityTitle">
        <div class="profile-card-heading"><span class="profile-section-icon"><i data-lucide="key-round" aria-hidden="true"></i></span><div><h2 id="profileSecurityTitle">Security</h2><p>Change your password using your current password to confirm this action.</p></div></div>
        <form id="profilePasswordForm" novalidate>
          <div class="row g-3">
            <div class="col-lg-4"><label class="form-label" for="currentPassword">Current Password <span class="required-mark">*</span></label><div class="profile-password-wrap"><input class="form-control" id="currentPassword" name="currentPassword" type="password" autocomplete="current-password" required><button class="profile-password-toggle" type="button" data-password-toggle="currentPassword" aria-label="Show current password" title="Show current password"><i data-lucide="eye" aria-hidden="true"></i></button></div><div class="invalid-feedback" data-error-for="currentPassword"></div></div>
            <div class="col-lg-4"><label class="form-label" for="newPassword">New Password <span class="required-mark">*</span></label><div class="profile-password-wrap"><input class="form-control" id="newPassword" name="newPassword" type="password" minlength="8" autocomplete="new-password" required><button class="profile-password-toggle" type="button" data-password-toggle="newPassword" aria-label="Show new password" title="Show new password"><i data-lucide="eye" aria-hidden="true"></i></button></div><div class="form-text">Use at least 8 characters.</div><div class="invalid-feedback" data-error-for="newPassword"></div></div>
            <div class="col-lg-4"><label class="form-label" for="confirmNewPassword">Confirm New Password <span class="required-mark">*</span></label><div class="profile-password-wrap"><input class="form-control" id="confirmNewPassword" name="confirmNewPassword" type="password" minlength="8" autocomplete="new-password" required><button class="profile-password-toggle" type="button" data-password-toggle="confirmNewPassword" aria-label="Show confirmation password" title="Show confirmation password"><i data-lucide="eye" aria-hidden="true"></i></button></div><div class="invalid-feedback" data-error-for="confirmNewPassword"></div></div>
          </div>
          <div class="profile-form-actions"><button class="btn btn-primary" type="submit"><i data-lucide="key-round" aria-hidden="true"></i>Change Password</button></div>
        </form>
      </section>
    </section>`;
  }

  function setError(form, name, message = '') {
    const input = form.elements[name];
    input?.classList.toggle('is-invalid', Boolean(message));
    const feedback = form.querySelector(`[data-error-for="${name}"]`);
    if (feedback) feedback.textContent = message;
  }

  function saveProfile(state, form) {
    if (form.dataset.committed === 'true' || profileCommitLocked) return;
    const user = currentUser(state);
    if (!user || user.status !== 'Active') return;
    const values = { name: normalizeName(form.elements.name.value), email: normalizeEmail(form.elements.email.value), phone: String(form.elements.phone.value || '').trim(), username: normalizeUsername(form.elements.username.value) };
    const otherUsers = state.mockUsers.filter(candidate => Number(candidate.id) !== Number(user.id));
    const emailUsed = otherUsers.some(candidate => normalizeEmail(candidate.email) === values.email);
    const usernameUsed = values.username && otherUsers.some(candidate => normalizeUsername(candidate.username).toLowerCase() === values.username.toLowerCase());
    const errors = {
      name: values.name ? '' : 'Full name is required.',
      email: !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(values.email) ? 'Enter a valid email address.' : emailUsed ? 'Email must be unique.' : '',
      phone: phoneIsValid(values.phone) ? '' : 'Enter a valid phone number.',
      username: usernameUsed ? 'Username must be unique.' : ''
    };
    Object.entries(errors).forEach(([name, message]) => setError(form, name, message));
    if (Object.values(errors).some(Boolean)) return;
    form.dataset.committed = 'true';
    profileCommitLocked = true;
    window.setTimeout(() => { profileCommitLocked = false; }, 350);
    Object.assign(user, { ...values, initials: initials(values.name), updatedAt: new Date().toISOString() });
    state.persist();
    window.PharmaCareApp.refreshTopbar();
    window.PharmaCareApp.refreshPage();
    window.PharmaCareComponents.showToast('success', 'Profile updated successfully.');
  }

  function changePassword(state, form) {
    if (form.dataset.committed === 'true' || passwordCommitLocked) return;
    const user = currentUser(state);
    if (!user || user.status !== 'Active') return;
    const current = form.elements.currentPassword.value;
    const next = form.elements.newPassword.value;
    const confirm = form.elements.confirmNewPassword.value;
    const errors = {
      currentPassword: !current ? 'Enter your current password.' : current !== user.password ? 'Your current password is incorrect.' : '',
      newPassword: !next ? 'Enter a new password.' : next.length < 8 ? 'New password must contain at least 8 characters.' : next === user.password ? 'Choose a password different from your current password.' : '',
      confirmNewPassword: !confirm ? 'Confirm your new password.' : confirm !== next ? 'New passwords do not match.' : ''
    };
    Object.entries(errors).forEach(([name, message]) => setError(form, name, message));
    if (Object.values(errors).some(Boolean)) return;
    form.dataset.committed = 'true';
    passwordCommitLocked = true;
    window.setTimeout(() => { passwordCommitLocked = false; delete form.dataset.committed; }, 350);
    user.password = next;
    user.updatedAt = new Date().toISOString();
    state.persist();
    form.reset();
    window.PharmaCareComponents.showToast('success', 'Password changed successfully.');
  }

  function bind(state) {
    const informationForm = document.getElementById('profileInformationForm');
    informationForm?.addEventListener('submit', event => { event.preventDefault(); saveProfile(state, informationForm); });
    informationForm?.querySelectorAll('input').forEach(input => input.addEventListener('input', () => setError(informationForm, input.name)));
    const passwordForm = document.getElementById('profilePasswordForm');
    passwordForm?.addEventListener('submit', event => { event.preventDefault(); changePassword(state, passwordForm); });
    passwordForm?.querySelectorAll('input').forEach(input => input.addEventListener('input', () => setError(passwordForm, input.name)));
    document.querySelectorAll('[data-password-toggle]').forEach(button => button.addEventListener('click', () => {
      const input = document.getElementById(button.dataset.passwordToggle); if (!input) return;
      const reveal = input.type === 'password'; input.type = reveal ? 'text' : 'password';
      const label = `${reveal ? 'Hide' : 'Show'} ${button.dataset.passwordToggle === 'currentPassword' ? 'current password' : button.dataset.passwordToggle === 'newPassword' ? 'new password' : 'confirmation password'}`;
      button.setAttribute('aria-label', label); button.title = label; button.innerHTML = `<i data-lucide="${reveal ? 'eye-off' : 'eye'}" aria-hidden="true"></i>`;
      window.PharmaCareComponents.refreshIcons(button); input.focus({ preventScroll: true });
    }));
  }

  function focusSecurity() {
    document.getElementById('profileSecurity')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
    window.setTimeout(() => document.getElementById('currentPassword')?.focus({ preventScroll: true }), 250);
  }

  return { render, bind, focusSecurity };
})();
