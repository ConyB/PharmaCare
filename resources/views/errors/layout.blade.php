<!doctype html>
{{-- Error pages must work with no database, session or signed-in user, so they use only static assets and the default brand. --}}
<html lang="en">
  <head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>@yield('heading') | {{ \App\Support\Brand::DEFAULT_NAME }}</title>
    <link rel="icon" type="image/png" href="{{ asset('assets/images/JOCINA_logo.png') }}">
    <link href="{{ asset('assets/vendor/bootstrap/bootstrap.min.css') }}" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('assets/css/app.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/components.css') }}">
  </head>
  <body>
    <main class="page-content d-flex flex-column justify-content-center" style="min-height: 100vh;">
      <section class="phase-placeholder">
        <div class="empty-state">
          <span class="empty-state-icon"><i data-lucide="@yield('icon', 'circle-alert')" aria-hidden="true"></i></span>
          <p class="text-secondary small mb-1">Error @yield('code')</p>
          <h1 class="h4">@yield('heading')</h1>
          <p>@yield('message')</p>
          <a class="btn btn-primary" href="{{ url('/') }}"><i data-lucide="arrow-left" aria-hidden="true"></i> Back to the pharmacy</a>
        </div>
      </section>
      <footer class="app-footer"><span>Developed with love</span><i data-lucide="heart" class="footer-heart" aria-hidden="true"></i><span>by BaCorn Tech</span></footer>
    </main>
    <script src="{{ asset('assets/vendor/lucide/lucide.min.js') }}"></script>
    <script>if (window.lucide) window.lucide.createIcons({ attrs: { 'stroke-width': 1.9 } });</script>
  </body>
</html>
