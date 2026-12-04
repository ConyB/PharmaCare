@props(['alerts'])
{{-- Each alert is count, label, description, icon, tone, page name and an optional `url`. The count is the figure from
     CurrentStock::summary() (L16). With a url (its page exists) View is a link, which may carry a filter such as the frozen
     data-dashboard-alert-filter status; without one it stays a button that says the page is not available yet. --}}
<div class="dashboard-alerts">
  @foreach ($alerts as $alert)
    <article class="dashboard-alert {{ $alert['tone'] }}">
      <span class="dashboard-alert-icon"><i data-lucide="{{ $alert['icon'] }}" aria-hidden="true"></i></span>
      <div><strong>{{ $alert['count'] ?? '—' }} {{ $alert['label'] }}</strong><p>{{ $alert['description'] }}</p></div>
      @if (! empty($alert['url']))
        <a href="{{ $alert['url'] }}" aria-label="View {{ $alert['label'] }}">View</a>
      @else
        <button type="button" data-unavailable="{{ $alert['page'] }}">View</button>
      @endif
    </article>
  @endforeach
</div>
