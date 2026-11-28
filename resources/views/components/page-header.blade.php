{{--
  Page title block with breadcrumbs and action buttons, as on the frozen module pages.
  Crumbs are text with chevrons; the last one is the current page. A crumb without a url is plain text.
  <x-page-header title="Medicine Categories" subtitle="Organize medicines." :crumbs="[['label' => 'Inventory'], ['label' => 'Categories']]">
    <button class="btn btn-primary" type="button">Add Category</button>   (the slot holds the action buttons)
  </x-page-header>
  Extra classes for a page's own CSS go on the tag: class="branches-header".
--}}
@props(['title', 'subtitle' => null, 'crumbs' => []])
<header {{ $attributes->class(['page-header']) }}>
  <div>
    @if ($crumbs)
      <nav class="breadcrumbs" aria-label="Breadcrumb">
        @foreach ($crumbs as $crumb)
          @if ($loop->last)
            <span aria-current="page">{{ $crumb['label'] }}</span>
          @else
            @if (! empty($crumb['url']))<a href="{{ $crumb['url'] }}">{{ $crumb['label'] }}</a>@else<span>{{ $crumb['label'] }}</span>@endif
            <i data-lucide="chevron-right" aria-hidden="true"></i>
          @endif
        @endforeach
      </nav>
    @endif
    <h1>{{ $title }}</h1>
    @if ($subtitle)<p>{{ $subtitle }}</p>@endif
  </div>
  @if ($slot->isNotEmpty())
    <div class="page-header-actions">{{ $slot }}</div>
  @endif
</header>
