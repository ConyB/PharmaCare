<!doctype html>
<html lang="en">
  <head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="description" content="Pharmacy Management System">
    <title>@yield('title', 'Dashboard') | {{ $brand->name }}</title>
    <link rel="icon" type="image/png" href="{{ asset('assets/images/JOCINA_logo.png') }}">
    <link href="{{ asset('assets/vendor/bootstrap/bootstrap.min.css') }}" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('assets/css/app.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/components.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/responsive.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/shell.css') }}">
    @stack('styles')
  </head>
  <body>
    <!-- Application Shell -->
    <div class="app-shell" id="appShell">
      @include('partials.sidebar')
      <div class="sidebar-overlay" id="sidebarOverlay" aria-hidden="true"></div>

      <div class="app-main">
        @include('partials.topbar')

        <!-- Main Page Content -->
        <main class="page-content" id="pageContent" tabindex="-1">
          @yield('content')
        </main>

        @include('partials.footer')
      </div>
    </div>

    <!-- Logout form, submitted after the confirmation dialog -->
    <form id="logoutForm" method="POST" action="{{ route('logout') }}" class="d-none">@csrf</form>

    @include('partials.toast')

    <!-- Modal forms pushed by the form-modal component -->
    @stack('modals')

    <!-- Shared Confirmation Dialog Foundation -->
    <div class="modal fade" id="confirmModal" tabindex="-1" aria-labelledby="confirmModalTitle" aria-hidden="true">
      <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content app-modal-content confirmation-modal">
          <div class="modal-body text-center p-4">
            <span class="confirmation-icon"><i data-lucide="circle-alert" aria-hidden="true"></i></span>
            <h2 class="h5 mt-3 mb-2" id="confirmModalTitle">Confirm action</h2>
            <p class="text-secondary small mb-0" id="confirmModalText">Please review this action before continuing.</p>
          </div>
          <div class="modal-footer justify-content-center border-0 pt-0 px-4 pb-4">
            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
            <button type="button" class="btn btn-danger" id="confirmModalAction">Confirm</button>
          </div>
        </div>
      </div>
    </div>

    <script src="{{ asset('assets/vendor/bootstrap/bootstrap.bundle.min.js') }}"></script>
    <script src="{{ asset('assets/vendor/lucide/lucide.min.js') }}"></script>
    <script src="{{ asset('assets/js/components.js') }}"></script>
    <script src="{{ asset('assets/js/shell.js') }}"></script>
    <script src="{{ asset('assets/js/forms.js') }}"></script>
    @stack('scripts')
  </body>
</html>
