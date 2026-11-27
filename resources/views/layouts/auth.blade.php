<!doctype html>
<html lang="en">
  <head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="@yield('description', 'Sign in to the Pharmacy Management System')">
    <title>@yield('title') | {{ $brand->name }}</title>
    <link rel="icon" type="image/png" href="{{ asset('assets/images/JOCINA_logo.png') }}">
    <link href="{{ asset('assets/vendor/bootstrap/bootstrap.min.css') }}" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('assets/css/app.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/components.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/auth.css') }}">
  </head>
  <body class="auth-page">
    <main class="auth-layout">
      <!-- Authentication Visual Panel -->
      <section class="auth-visual-panel" aria-label="Pharmacy workspace introduction">
        <div class="auth-visual-content">
          @include('auth.partials.brand', ['variant' => 'light'])
          <div class="auth-visual-copy">@yield('visual')</div>
        </div>
      </section>

      <section class="auth-form-panel">
        <div class="auth-form-wrap">
          @yield('form')
        </div>
        <!-- Authentication Footer -->
        <footer class="auth-footer"><span>Developed with love</span><i data-lucide="heart" class="footer-heart" aria-hidden="true"></i><span>by BaCorn Tech</span></footer>
      </section>
    </main>
    @include('partials.toast')
    <script src="{{ asset('assets/vendor/lucide/lucide.min.js') }}"></script>
    <script src="{{ asset('assets/js/components.js') }}"></script>
    <script src="{{ asset('assets/js/login.js') }}"></script>
  </body>
</html>
