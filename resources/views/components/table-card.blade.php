{{--
  A table inside the frozen card, with the footer and pagination when a paginator is given.
  Controllers use ->paginate(5)->withQueryString(), so page links keep search and status.
  The pager is the numbered one by default; pager="vendor.pagination.previous-next" shows Previous and Next only (Purchases).
  <x-table-card :paginator="$categories" label="categories">
    <x-slot:head><tr><th>Name</th><th class="table-actions">Actions</th></tr></x-slot:head>
    @foreach ($categories as $category) <tr>...</tr> @endforeach
  </x-table-card>
--}}
@props(['paginator' => null, 'label' => 'records', 'pager' => 'vendor.pagination.app'])
<article {{ $attributes->merge(['class' => 'app-card table-card']) }}>
  <div class="table-responsive">
    <table class="table app-table">
      <thead>{{ $head }}</thead>
      <tbody>{{ $slot }}</tbody>
    </table>
  </div>
  @if ($paginator)
    <div class="table-footer">
      <span>Showing {{ $paginator->firstItem() ?? 0 }}–{{ $paginator->lastItem() ?? 0 }} of {{ $paginator->total() }} {{ $label }}</span>
      {{ $paginator->links($pager) }}
    </div>
  @endif
</article>
