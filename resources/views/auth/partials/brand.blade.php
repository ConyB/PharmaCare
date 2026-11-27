<a href="{{ route('login') }}" class="auth-brand auth-brand-{{ $variant }}" aria-label="Pharmacy Management System login">
  <span class="auth-brand-mark">@if ($brand->logoUrl)<img class="auth-custom-logo" src="{{ $brand->logoUrl }}" alt="">@else<i data-lucide="cross" aria-hidden="true"></i>@endif</span>
  <span><strong>{{ $brand->name }}</strong><small>Management System</small></span>
</a>
