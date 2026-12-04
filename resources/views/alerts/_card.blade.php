{{-- One frozen alerts summary card (alerts.js). @include('alerts._card', ['tone' => 'warning', 'icon' => 'package-minus',
     'label' => 'Low Stock Medicines', 'value' => 3, 'note' => 'At or below reorder level']). tone: warning, danger or info. --}}
<article class="app-card alerts-summary-card {{ $tone }}">
  <span><i data-lucide="{{ $icon }}" aria-hidden="true"></i></span>
  <div><span>{{ $label }}</span><strong>{{ $value }}</strong><small>{{ $note }}</small></div>
</article>
