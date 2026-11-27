<!doctype html>
<html lang="en">
  <head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Foundation Check | JOCINA Pharmacy</title>
    <link rel="icon" type="image/png" href="{{ asset('assets/images/JOCINA_logo.png') }}">
    <link href="{{ asset('assets/vendor/bootstrap/bootstrap.min.css') }}" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('assets/css/app.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/components.css') }}">
  </head>
  <body>
    <main class="container py-5">
      <h1 id="foundation-check-heading">Foundation check</h1>
      <p>Temporary page. It confirms the frozen assets load through Laravel and shows no application data.</p>
      <div class="mb-3">
        <button type="button" class="btn btn-primary"><i data-lucide="check" aria-hidden="true"></i> Primary button</button>
        <button type="button" class="btn btn-outline-secondary">Secondary button</button>
      </div>
      <div class="alert alert-info" role="status">Bootstrap alert</div>
      <footer class="app-footer"><span>Developed with love</span><i data-lucide="heart" class="footer-heart" aria-hidden="true"></i><span>by BaCorn Tech</span></footer>
    </main>
    <script src="{{ asset('assets/vendor/lucide/lucide.min.js') }}"></script>
    <script>lucide.createIcons();</script>
  </body>
</html>
