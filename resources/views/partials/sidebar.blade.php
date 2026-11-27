<!-- Application Sidebar. The items come from App\Support\Navigation, filtered by role. -->
<aside class="app-sidebar" id="appSidebar" aria-label="Main navigation">
  <div class="sidebar-brand">
    <a href="{{ route('dashboard') }}" aria-label="{{ $brand->name }} home" class="d-flex align-items-center gap-3 text-decoration-none text-white">
      <span class="brand-mark">@if ($brand->logoUrl)<img src="{{ $brand->logoUrl }}" alt="">@else<i data-lucide="cross" aria-hidden="true"></i>@endif</span>
      <span class="brand-copy"><strong>{{ $brand->name }}</strong><span>Management System</span></span>
    </a>
    <button class="sidebar-close" id="sidebarClose" type="button" aria-label="Close navigation"><i data-lucide="x" aria-hidden="true"></i></button>
  </div>
  <nav class="sidebar-nav">
    @foreach ($navigationGroups as $group)
      <div class="nav-section">
        @if (! $loop->first && isset($group[0]['section']))
          <span class="nav-section-label">{{ $group[0]['section'] }}</span>
        @endif
        @foreach ($group as $item)
          @if (isset($item['children']))
            @php($groupActive = collect($item['children'])->contains(fn ($child) => $child['route'] && request()->routeIs($child['route'])))
            <div class="nav-group">
              <button type="button" class="nav-group-toggle" data-group="{{ $item['id'] }}" aria-expanded="true" title="{{ $item['label'] }}">
                <i data-lucide="{{ $item['icon'] }}" aria-hidden="true"></i><span class="nav-link-label">{{ $item['label'] }}</span><i data-lucide="chevron-down" class="nav-chevron" aria-hidden="true"></i>
              </button>
              <div class="nav-submenu is-open"><div><div class="nav-submenu-inner">
                @foreach ($item['children'] as $child)
                  @include('partials.sidebar-item', ['item' => $child])
                @endforeach
              </div></div></div>
            </div>
          @else
            @include('partials.sidebar-item', ['item' => $item])
          @endif
        @endforeach
      </div>
    @endforeach
  </nav>
</aside>
