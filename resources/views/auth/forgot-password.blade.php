@extends('layouts.auth')
@section('title', 'Forgot Password')
@section('description', 'Password help for the Pharmacy Management System')

@section('visual')
  <span class="auth-kicker">Account support</span>
  <h1>Back to what matters.</h1>
  <p>Find out how to get back into your pharmacy workspace.</p>
@endsection

@section('form')
  <a class="auth-back-link" href="{{ route('login') }}"><i data-lucide="arrow-left" aria-hidden="true"></i>Back to Sign In</a>
  <div class="auth-heading auth-heading-spaced"><span class="auth-heading-icon"><i data-lucide="key-round" aria-hidden="true"></i></span><h1>Forgot password?</h1><p>Enter your email or username and we will show you how to get help resetting your password.</p></div>

  @if (session('help_shown'))
    <section class="auth-success" id="resetSuccess" aria-live="polite"><span><i data-lucide="circle-check" aria-hidden="true"></i></span><h2>Contact your administrator</h2><p>Password reset by email is not available yet. Ask your pharmacy administrator to help you reset your password.</p><a class="btn btn-outline-primary" href="{{ route('login') }}"><i data-lucide="arrow-left" aria-hidden="true"></i>Back to Login</a></section>
  @else
    <form id="forgotPasswordForm" method="POST" action="{{ route('password.email') }}" novalidate>
      @csrf
      <div class="mb-4">
        <label class="form-label" for="resetEmail">Email address or username</label>
        {{-- Only text is printed: Handler::invalid() (Foundation\Exceptions\Handler.php:897) saves the ORIGINAL request's input,
             the one Routing\Pipeline::handleException() (line 51) passes it, not ForgotPasswordRequest's cleaned copy, so a posted
             list can still be saved as old input and must never reach e(), which would throw (L20B, plan D30). --}}
        <div class="auth-input-icon"><i data-lucide="mail" aria-hidden="true"></i><input class="form-control @error('identity') is-invalid @enderror" id="resetEmail" name="identity" type="text" value="{{ is_string(old('identity')) ? old('identity') : '' }}" autocomplete="username" placeholder="name@example.com or username" aria-describedby="resetEmailError" required></div>
        <div class="invalid-feedback @error('identity') d-block @enderror" id="resetEmailError">{{ $errors->first('identity') }}</div>
      </div>
      <button class="btn btn-primary auth-submit" id="resetSubmit" type="submit"><span>Continue</span><i data-lucide="arrow-right" aria-hidden="true"></i></button>
    </form>
  @endif
@endsection
