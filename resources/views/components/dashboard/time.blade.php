@props(['at'])
{{-- The ONE date-and-time format of the dashboard tables (plan D25 decision 7), in Africa/Kampala: "3 Dec, 4:10 PM". The frozen
     tables showed the time alone, which is ambiguous once rows come from earlier days (a deliberate difference). No year.
     <x-dashboard.time :at="$sale->sale_date" /> --}}
<time datetime="{{ $at->toIso8601String() }}">{{ $at->format('j M, g:i A') }}</time>
