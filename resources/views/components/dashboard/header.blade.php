@props(['copy'])
@php
    $user = auth()->user();
    $branch = app(\App\Support\ActiveBranch::class)->current(request());
@endphp
<section class="dashboard-header">
  <div>
    @include('partials.breadcrumbs', ['crumbs' => [['label' => 'Dashboard', 'url' => route('dashboard')]]])
    <h1>Welcome back, {{ strtok($user->name, ' ') }}.</h1>
    <p>{{ $copy }} <strong>{{ $branch?->name }}</strong></p>
  </div>
  <span class="dashboard-date"><i data-lucide="calendar-days" aria-hidden="true"></i>{{ now()->timezone(config('app.timezone'))->format('l, j F Y') }}</span>
</section>
