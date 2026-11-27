@props(['actions'])
{{-- Each action is label, description, icon, page name and an optional primary flag. None navigates until its module exists. --}}
<div class="quick-actions">
  @foreach ($actions as $action)
    <button type="button" class="quick-action {{ ($action['primary'] ?? false) ? 'primary' : '' }}" data-unavailable="{{ $action['page'] }}">
      <span class="quick-action-icon"><i data-lucide="{{ $action['icon'] }}" aria-hidden="true"></i></span>
      <span><strong>{{ $action['label'] }}</strong><span>{{ $action['description'] }}</span></span>
    </button>
  @endforeach
</div>
