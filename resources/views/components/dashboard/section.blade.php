@props(['title', 'action' => null, 'actionLabel' => 'View All'])
<section class="dashboard-section">
  <div class="dashboard-section-heading">
    <h2>{{ $title }}</h2>
    @if ($action)
      <button type="button" data-unavailable="{{ $action }}">{{ $actionLabel }}<i data-lucide="arrow-up-right" aria-hidden="true"></i></button>
    @endif
  </div>
  {{ $slot }}
</section>
