{{-- Previous and Next only, as the frozen Purchases list has it (two secondary buttons, no page numbers). Use it through
     <x-table-card :paginator="..." pager="vendor.pagination.previous-next">. Other lists keep the numbered vendor.pagination.app.
     A button that cannot be used is a disabled span, not a link. --}}
<nav aria-label="Pagination" class="previous-next-pager">
  @if ($paginator->onFirstPage())
    <span class="btn btn-secondary disabled" aria-disabled="true">Previous</span>
  @else
    <a class="btn btn-secondary" href="{{ $paginator->previousPageUrl() }}" rel="prev">Previous</a>
  @endif
  @if ($paginator->hasMorePages())
    <a class="btn btn-secondary" href="{{ $paginator->nextPageUrl() }}" rel="next">Next</a>
  @else
    <span class="btn btn-secondary disabled" aria-disabled="true">Next</span>
  @endif
</nav>
