@props(['label', 'note', 'icon', 'tone' => 'primary'])
{{-- Empty KPI tile: the value is a dash until the figure's module exists. --}}
<article class="app-card stat-card">
  <span class="stat-card-icon" style="color:var(--{{ $tone }});background:var(--{{ $tone }}-soft, var(--primary-soft))"><i data-lucide="{{ $icon }}" aria-hidden="true"></i></span>
  <div><span class="stat-label">{{ $label }}</span><strong class="stat-value">—</strong><span class="stat-note">{{ $note }}</span></div>
</article>
