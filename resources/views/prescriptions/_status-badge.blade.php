{{-- The frozen prescription status badge: colour and icon per status. $status: App\Enums\PrescriptionStatus. --}}
<span class="badge-status {{ $status->badgeClass() }}"><i data-lucide="{{ $status->icon() }}" aria-hidden="true"></i>{{ $status->value }}</span>
