{{-- One sidebar entry. Items whose page does not exist yet stay focusable buttons and show a toast. --}}
@if ($item['route'])
  <a href="{{ route($item['route']) }}" class="nav-link-item {{ \App\Support\Navigation::isActive($item['route']) ? 'active' : '' }}" title="{{ $item['label'] }}" @if (\App\Support\Navigation::isActive($item['route'])) aria-current="page" @endif>
    <i data-lucide="{{ $item['icon'] }}" aria-hidden="true"></i><span class="nav-link-label">{{ $item['label'] }}</span>
  </a>
@else
  <button type="button" class="nav-link-item" data-unavailable="{{ $item['label'] }}" title="{{ $item['label'] }}">
    <i data-lucide="{{ $item['icon'] }}" aria-hidden="true"></i><span class="nav-link-label">{{ $item['label'] }}</span>
  </button>
@endif
