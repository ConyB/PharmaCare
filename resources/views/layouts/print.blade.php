<!doctype html>
<html lang="en">
  {{-- The print layout (plan section 17, L13 plan D22 decision 2): receipt print layouts stay separate from the app shell.
       No sidebar, top bar, footer, branch switcher, toast stack, modals or shell script: only what a printout needs. It
       loads the app's variables and font stack (app.css), the card and buttons (components.css) and the frozen receipt
       classes (sales.css, settings.css); receipt-print.css adapts the page to having no shell. --}}
  <head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') | {{ $pageBrandName }}</title>
    <link rel="icon" type="image/png" href="{{ asset('assets/images/JOCINA_logo.png') }}">
    <link href="{{ asset('assets/vendor/bootstrap/bootstrap.min.css') }}" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('assets/css/app.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/components.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/sales.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/settings.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/receipt-print.css') }}">
  </head>
  <body class="print-body">
    <main class="print-page">
      @yield('content')
    </main>
    @stack('scripts')
  </body>
</html>
