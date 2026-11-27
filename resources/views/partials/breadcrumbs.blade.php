{{-- Breadcrumb trail. Pass $crumbs as [['label' => 'Medicines', 'url' => '/medicines'], ...]; the last item is the current page. --}}
<nav aria-label="breadcrumb">
  <ol class="breadcrumb">
    @foreach ($crumbs as $crumb)
      @if ($loop->last)
        <li class="breadcrumb-item active" aria-current="page">{{ $crumb['label'] }}</li>
      @else
        <li class="breadcrumb-item"><a href="{{ $crumb['url'] }}">{{ $crumb['label'] }}</a></li>
      @endif
    @endforeach
  </ol>
</nav>
