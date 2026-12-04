@props(['copy', 'today' => null])
@php
    $user = auth()->user();
    $branch = app(\App\Support\ActiveBranch::class)->current(request());
    // The dashboard passes the same "today" its figures use (DashboardData), so a page built across midnight never shows
    // one day in the header and the other day's sales below it.
    $date = $today ?? now()->timezone(config('app.timezone'));
@endphp
<section class="dashboard-header">
  <div>
    @include('partials.breadcrumbs', ['crumbs' => [['label' => 'Dashboard', 'url' => route('dashboard')]]])
    <h1>Welcome back, {{ strtok($user->name, ' ') }}.</h1>
    <p>{{ $copy }} <strong>{{ $branch?->name }}</strong></p>
  </div>
  <span class="dashboard-date"><i data-lucide="calendar-days" aria-hidden="true"></i>{{ $date->format('l, j F Y') }}</span>
</section>
