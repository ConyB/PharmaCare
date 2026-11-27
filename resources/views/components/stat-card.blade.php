{{--
  One summary figure. The value stays a dash until the page has a real figure.
  <x-stat-card label="Total Categories" :value="$total" note="Across the catalog" icon="tags" tone="primary" />
--}}
@props(['label', 'icon', 'note' => null, 'value' => '—', 'tone' => 'primary'])
<article class="app-card stat-card">
  <span class="stat-card-icon" style="color:var(--{{ $tone }});background:var(--{{ $tone }}-soft, var(--primary-soft))"><i data-lucide="{{ $icon }}" aria-hidden="true"></i></span>
  <div><span class="stat-label">{{ $label }}</span><strong class="stat-value">{{ $value }}</strong>@if ($note)<span class="stat-note">{{ $note }}</span>@endif</div>
</article>
