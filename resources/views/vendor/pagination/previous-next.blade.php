{{-- Previous and Next only, as the frozen Purchases list has it (no page numbers). Use it through
     <x-table-card :paginator="..." pager="vendor.pagination.previous-next">. Other lists keep the numbered vendor.pagination.app. --}}
<nav aria-label="Pagination">
  <ul class="pagination pagination-sm app-pagination">
    <li class="page-item {{ $paginator->onFirstPage() ? 'disabled' : '' }}">
      @if ($paginator->onFirstPage())<span class="page-link">Previous</span>@else<a class="page-link" href="{{ $paginator->previousPageUrl() }}" rel="prev">Previous</a>@endif
    </li>
    <li class="page-item {{ $paginator->hasMorePages() ? '' : 'disabled' }}">
      @if ($paginator->hasMorePages())<a class="page-link" href="{{ $paginator->nextPageUrl() }}" rel="next">Next</a>@else<span class="page-link">Next</span>@endif
    </li>
  </ul>
</nav>
