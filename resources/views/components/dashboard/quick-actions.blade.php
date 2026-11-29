@props(['actions'])
{{-- Each action is label, description, icon, page name and an optional primary flag. An action with a `route` (its page
     exists) is a link; the others stay buttons that say the page is not available yet, until their module exists. --}}
<div class="quick-actions">
  @foreach ($actions as $action)
    @if (! empty($action['route']))
      <a href="{{ route($action['route']) }}" class="quick-action text-decoration-none {{ ($action['primary'] ?? false) ? 'primary' : '' }}">
        <span class="quick-action-icon"><i data-lucide="{{ $action['icon'] }}" aria-hidden="true"></i></span>
        <span><strong>{{ $action['label'] }}</strong><span>{{ $action['description'] }}</span></span>
      </a>
    @else
      <button type="button" class="quick-action {{ ($action['primary'] ?? false) ? 'primary' : '' }}" data-unavailable="{{ $action['page'] }}">
        <span class="quick-action-icon"><i data-lucide="{{ $action['icon'] }}" aria-hidden="true"></i></span>
        <span><strong>{{ $action['label'] }}</strong><span>{{ $action['description'] }}</span></span>
      </button>
    @endif
  @endforeach
</div>
