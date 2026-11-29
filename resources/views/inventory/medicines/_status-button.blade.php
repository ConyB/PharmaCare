{{-- The Activate / Deactivate button with its confirmation (Administrator only). $iconOnly: the list's round button or the
     details page's text button. Each is its own action, safe to repeat. --}}
@if ($medicine->status === \App\Enums\RecordStatus::Active)
  <x-confirm-form :action="route('medicines.deactivate', $medicine)" method="PATCH" title="Deactivate Medicine?"
    message="This medicine will no longer be available for new sales. Existing stock and historical records will remain unchanged."
    confirm-label="Deactivate" :label="'Deactivate '.$medicine->name" class="btn btn-danger">
    @if ($iconOnly)<i data-lucide="circle-pause" aria-hidden="true"></i>@else Deactivate @endif
  </x-confirm-form>
@else
  <x-confirm-form :action="route('medicines.activate', $medicine)" method="PATCH" title="Activate Medicine?"
    message="This medicine will be available for future sales when stock is available."
    confirm-label="Activate" :label="'Activate '.$medicine->name" class="btn btn-primary">
    @if ($iconOnly)<i data-lucide="circle-play" aria-hidden="true"></i>@else Activate @endif
  </x-confirm-form>
@endif
