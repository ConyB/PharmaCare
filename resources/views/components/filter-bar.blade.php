{{--
  Search + status filters as a normal GET form. Search submits with Enter or the Search button,
  status submits when changed. Reset shows only while a filter is active and returns to the plain list.
  <x-filter-bar :action="route('categories.index')" placeholder="Search categories..." />
  Extra controls go in the slot (wrap each in <div class="filter-control">). Read the values with
  request('search') and request('status'); sort only by fields you whitelist.
--}}
@props(['action', 'placeholder' => 'Search...', 'label' => 'Filters', 'statuses' => true])
@php
    $search = (string) request('search', '');
    $status = (string) request('status', 'all');
    $filtersActive = $search !== '' || ($status !== 'all' && $status !== '') || collect(request()->query())->except(['search', 'status', 'page'])->filter()->isNotEmpty();
@endphp
<form class="filter-bar mb-3" method="GET" action="{{ $action }}" aria-label="{{ $label }}">
  <div class="filter-control search-control">
    <label class="form-label" for="filterSearch">Search</label>
    <div class="input-icon"><i data-lucide="search" aria-hidden="true"></i><input class="form-control" id="filterSearch" name="search" type="search" value="{{ $search }}" placeholder="{{ $placeholder }}" maxlength="100" autocomplete="off"></div>
  </div>
  @if ($statuses)
    <div class="filter-control">
      <label class="form-label" for="filterStatus">Status</label>
      <select class="form-select" id="filterStatus" name="status" data-auto-submit>
        <option value="all">All Statuses</option>
        @foreach (\App\Enums\RecordStatus::cases() as $option)
          <option value="{{ $option->value }}" @selected($status === $option->value)>{{ $option->value }}</option>
        @endforeach
      </select>
    </div>
  @endif
  {{ $slot }}
  <div class="filter-actions">
    <button class="btn btn-primary" type="submit"><i data-lucide="search" aria-hidden="true"></i>Search</button>
    @if ($filtersActive)
      <a class="btn btn-outline-primary" href="{{ $action }}"><i data-lucide="rotate-ccw" aria-hidden="true"></i>Reset Filters</a>
    @endif
  </div>
</form>
