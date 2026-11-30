@props(['title', 'action' => null, 'actionLabel' => 'View All', 'route' => null])
{{-- The heading action is a link when its page exists (`route`), else a button that says the page is not available yet. --}}
<section class="dashboard-section">
  <div class="dashboard-section-heading">
    <h2>{{ $title }}</h2>
    @if ($route)
      <a href="{{ route($route) }}">{{ $actionLabel }}<i data-lucide="arrow-up-right" aria-hidden="true"></i></a>
    @elseif ($action)
      <button type="button" data-unavailable="{{ $action }}">{{ $actionLabel }}<i data-lucide="arrow-up-right" aria-hidden="true"></i></button>
    @endif
  </div>
  {{ $slot }}
</section>
