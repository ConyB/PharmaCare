@props(['alerts'])
<div class="dashboard-alerts">
  @foreach ($alerts as $alert)
    <article class="dashboard-alert {{ $alert['tone'] }}">
      <span class="dashboard-alert-icon"><i data-lucide="{{ $alert['icon'] }}" aria-hidden="true"></i></span>
      <div><strong>— {{ $alert['label'] }}</strong><p>{{ $alert['description'] }}</p></div>
      <button type="button" data-unavailable="{{ $alert['page'] }}">View</button>
    </article>
  @endforeach
</div>
