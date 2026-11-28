@props(['label', 'note', 'icon', 'tone' => 'primary'])
{{-- Empty KPI tile: the shared stat card with its default dash, until the figure's module exists. --}}
<x-stat-card :label="$label" :note="$note" :icon="$icon" :tone="$tone" />
