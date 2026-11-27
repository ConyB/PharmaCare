{{-- The frozen pagination markup for Laravel's paginator. Use it through <x-table-card :paginator="..."> --}}
<nav aria-label="Pagination">
  <ul class="pagination pagination-sm app-pagination">
    <li class="page-item {{ $paginator->onFirstPage() ? 'disabled' : '' }}">
      @if ($paginator->onFirstPage())<span class="page-link">Previous</span>@else<a class="page-link" href="{{ $paginator->previousPageUrl() }}" rel="prev">Previous</a>@endif
    </li>
    @foreach ($elements as $element)
      @if (is_string($element))
        <li class="page-item disabled"><span class="page-link">{{ $element }}</span></li>
      @else
        @foreach ($element as $number => $url)
          @if ($number === $paginator->currentPage())
            <li class="page-item active"><span class="page-link" aria-current="page">{{ $number }}</span></li>
          @else
            <li class="page-item"><a class="page-link" href="{{ $url }}" aria-label="Page {{ $number }}">{{ $number }}</a></li>
          @endif
        @endforeach
      @endif
    @endforeach
    <li class="page-item {{ $paginator->hasMorePages() ? '' : 'disabled' }}">
      @if ($paginator->hasMorePages())<a class="page-link" href="{{ $paginator->nextPageUrl() }}" rel="next">Next</a>@else<span class="page-link">Next</span>@endif
    </li>
  </ul>
</nav>
