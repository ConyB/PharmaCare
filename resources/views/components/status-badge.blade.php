{{--
  Active / Inactive badge. Accepts the text or the RecordStatus enum.
  <x-status-badge :status="$category->status" />
--}}
@props(['status'])
@php
    $label = $status instanceof \BackedEnum ? $status->value : (string) $status;
    $active = $label === 'Active';
@endphp
<span class="badge-status {{ $active ? 'success' : 'neutral' }}"><i data-lucide="{{ $active ? 'circle-check' : 'circle-pause' }}" aria-hidden="true"></i>{{ $label }}</span>
