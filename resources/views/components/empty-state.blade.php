{{--
  Shown instead of a table when there is nothing to list. Two cases, same component:
  no records at all  <x-empty-state icon="folder-plus" title="No categories yet." text="Create one to begin."><button ...>Add</button></x-empty-state>
  no filter results  <x-empty-state icon="filter-x" title="No categories match the selected filters." text="Reset filters to restore the list." :reset-url="route('categories.index')" />
--}}
@props(['icon', 'title', 'text', 'resetUrl' => null])
<article class="app-card">
  <div class="empty-state">
    <span class="empty-state-icon"><i data-lucide="{{ $icon }}" aria-hidden="true"></i></span>
    <h2>{{ $title }}</h2>
    <p>{{ $text }}</p>
    @if ($resetUrl)
      <a class="btn btn-outline-primary mt-3" href="{{ $resetUrl }}"><i data-lucide="rotate-ccw" aria-hidden="true"></i>Reset Filters</a>
    @endif
    @if ($slot->isNotEmpty())<div class="mt-3">{{ $slot }}</div>@endif
  </div>
</article>
