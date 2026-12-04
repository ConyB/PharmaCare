@props(['label', 'value', 'note', 'icon', 'tone' => 'primary'])
{{-- One dashboard KPI tile: the shared stat card with the figure the controller passes (App\Support\DashboardData). --}}
<x-stat-card :label="$label" :value="$value" :note="$note" :icon="$icon" :tone="$tone" />
