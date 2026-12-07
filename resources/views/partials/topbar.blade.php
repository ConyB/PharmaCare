<!-- Top Navigation -->
<header class="app-topbar" id="appTopbar">
  <div class="topbar-context">
    <button class="sidebar-toggle sidebar-toggle-mobile" id="mobileMenuToggle" type="button" aria-label="Open navigation"><i data-lucide="menu" aria-hidden="true"></i></button>
    <button class="sidebar-toggle sidebar-toggle-desktop" id="desktopSidebarToggle" type="button" aria-label="Collapse navigation" aria-pressed="false"><i data-lucide="panel-left-close" aria-hidden="true"></i></button>
    <div class="topbar-context-copy"><span class="topbar-context-title" id="topbarTitle">@yield('title', 'Dashboard')</span><span class="topbar-context-subtitle">Pharmacy operations workspace</span></div>
  </div>

  @if ($currentUser->isAdministrator())
    <form class="topbar-branch-form" method="POST" action="{{ route('branch-context.update') }}" id="branchForm">
      @csrf
      <label class="topbar-branch" for="activeBranch"><span>Branch</span>
        <select id="activeBranch" name="branch_id" aria-label="Active branch">
          @foreach ($switchableBranches as $branchOption)
            <option value="{{ $branchOption->id }}" @selected($branchOption->id === $activeBranch->id)>{{ $branchOption->name }}</option>
          @endforeach
        </select>
      </label>
      <noscript><button type="submit" class="btn btn-sm btn-outline-primary">Switch</button></noscript>
    </form>
  @else
    <div class="topbar-branch topbar-branch-readonly"><span>Branch</span><strong>{{ $activeBranch->name }}</strong></div>
  @endif

  <div class="account-menu">
    <button class="account-trigger" id="accountTrigger" type="button" aria-haspopup="true" aria-expanded="false">
      <span class="avatar">{{ $currentUser->initials() }}</span>
      <span class="account-copy"><strong>{{ $currentUser->name }}</strong><span>{{ $currentUser->role->name }}</span></span>
      <i data-lucide="chevron-down" aria-hidden="true"></i>
    </button>
    <div class="account-dropdown" id="accountDropdown" role="menu">
      {{-- Links since L18 (plan D27): the same look as the buttons (app.css). Change Password opens the Security section.
           System Settings is a link since L19 (plan D28), for the Administrator only (the route is role:ADMIN as well). --}}
      <a href="{{ route('profile.edit') }}" role="menuitem"><i data-lucide="circle-user-round" aria-hidden="true"></i>My Profile</a>
      <a href="{{ route('profile.edit') }}#profileSecurity" role="menuitem"><i data-lucide="key-round" aria-hidden="true"></i>Change Password</a>
      @can('is-admin')
        <a href="{{ route('settings.edit') }}" role="menuitem"><i data-lucide="settings" aria-hidden="true"></i>System Settings</a>
      @endcan
      <hr>
      <button type="button" class="logout-option" id="logoutButton" role="menuitem"><i data-lucide="log-out" aria-hidden="true"></i>Logout</button>
    </div>
  </div>
</header>
