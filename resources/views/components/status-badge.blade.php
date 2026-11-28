{{--
  Active / Inactive badge. Accepts the text or the RecordStatus enum.
  <x-status-badge :status="$category->status" />
  Pass :icon="false" for the text-only badge (the Branches screen).
--}}
@props(['status', 'icon' => true])
@php
    $label = $status instanceof \BackedEnum ? $status->value : (string) $status;
    $active = $label === 'Active';
@endphp
<span class="badge-status {{ $active ? 'success' : 'neutral' }}">@if ($icon)<i data-lucide="{{ $active ? 'circle-check' : 'circle-pause' }}" aria-hidden="true"></i>@endif{{ $label }}</span>
