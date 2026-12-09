@extends('layouts.auth')
@section('title', 'Login')

@section('visual')
  <span class="auth-kicker">One reliable workspace</span>
  <h1>Smarter pharmacy operations.</h1>
  <p>Manage medicines, stock, sales and daily pharmacy operations with clarity.</p>
@endsection

@section('form')
  @include('auth.partials.brand', ['variant' => 'dark'])
  <div class="auth-heading">
    <h2>Welcome back</h2>
    <p>Sign in to continue to your pharmacy workspace.</p>
  </div>

  <form id="loginForm" method="POST" action="{{ route('login.store') }}" novalidate>
    @csrf
    <div class="auth-inline-feedback {{ $errors->has('login') ? '' : 'd-none' }}" id="loginError" role="alert" aria-live="assertive">
      @if ($errors->has('login'))<i data-lucide="circle-x" aria-hidden="true"></i><span>{{ $errors->first('login') }}</span>@endif
    </div>
    <div class="mb-3">
      <label class="form-label" for="loginEmail">Email address</label>
      <div class="auth-input-icon">
        <i data-lucide="mail" aria-hidden="true"></i>
        {{-- Only text is printed: Handler::invalid() (Foundation\Exceptions\Handler.php:897) saves the ORIGINAL request's input,
             the one Routing\Pipeline::handleException() (line 51) passes it, not LoginRequest's cleaned copy, so a posted list can
             still be saved as old input and must never reach e(), which would throw (L20B, plan D30). --}}
        <input class="form-control @error('identity') is-invalid @enderror" id="loginEmail" name="identity" type="text" value="{{ is_string(old('identity')) ? old('identity') : '' }}" autocomplete="username" placeholder="name@example.com or username" aria-describedby="loginEmailError" required>
      </div>
      <div class="invalid-feedback @error('identity') d-block @enderror" id="loginEmailError">{{ $errors->first('identity') }}</div>
    </div>
    <div class="mb-3">
      <label class="form-label" for="loginPassword">Password</label>
      <!-- Password Visibility Toggle -->
      <div class="auth-input-icon auth-password-wrap">
        <i data-lucide="lock-keyhole" aria-hidden="true"></i>
        <input class="form-control @error('password') is-invalid @enderror" id="loginPassword" name="password" type="password" autocomplete="current-password" placeholder="Enter your password" aria-describedby="loginPasswordError" required>
        <button class="password-toggle" id="passwordToggle" type="button" aria-label="Show password" title="Show password"><i data-lucide="eye" aria-hidden="true"></i></button>
      </div>
      <div class="invalid-feedback @error('password') d-block @enderror" id="loginPasswordError">{{ $errors->first('password') }}</div>
    </div>
    <div class="auth-options mb-4">
      <div class="form-check">
        <input class="form-check-input" id="rememberMe" name="remember" type="checkbox" value="1" @checked(old('remember'))>
        <label class="form-check-label" for="rememberMe">Remember me</label>
      </div>
      <a class="auth-link" href="{{ route('password.request') }}">Forgot password?</a>
    </div>
    <button class="btn btn-primary auth-submit" id="loginSubmit" type="submit"><span>Sign In</span><i data-lucide="arrow-right" aria-hidden="true"></i></button>
  </form>
@endsection
