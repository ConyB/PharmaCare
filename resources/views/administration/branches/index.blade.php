@extends('layouts.app')
@section('title', 'Branches')

@push('styles')
  <link rel="stylesheet" href="{{ asset('assets/css/branches.css') }}">
@endpush
@push('scripts')
  <script src="{{ asset('assets/js/branch-details.js') }}"></script>
@endpush

{{-- $branches: paginator with users_count (all assigned users) and active_users_count.
     $failedBranch: the saved record of a failed Edit, so the reopened modal shows its real status and main lock. --}}
@section('content')
  <section class="branches-page">
    <x-page-header class="branches-header" title="Branches" subtitle="Manage pharmacy locations and their operational availability."
      :crumbs="[['label' => 'Administration'], ['label' => 'Branches']]">
      <x-modal-button target="branch-add" class="btn btn-primary"><i data-lucide="plus" aria-hidden="true"></i>Add Branch</x-modal-button>
    </x-page-header>

    <x-filter-bar class="branch-filters" :action="route('branches.index')" placeholder="Search branches..." label="Branch filters" search-label="Search branches" />

    <x-table-card class="branches-table" :paginator="$branches" label="branches">
      <x-slot:head>
        <tr><th>Branch</th><th>Code</th><th>Contact</th><th>Address</th><th>Type</th><th>Status</th><th class="table-actions">Actions</th></tr>
      </x-slot:head>

      @forelse ($branches as $branch)
        @php
          $isActive = $branch->status === \App\Enums\RecordStatus::Active;
          $blockedMessage = match (true) {
              ! $isActive => null,
              $branch->is_main => 'Assign another active branch as the Main Branch before deactivating this branch.',
              $branch->active_users_count > 0 => 'Reassign active staff before deactivating this branch.',
              default => null,
          };
          $details = [
              'id' => $branch->id,
              'name' => $branch->name,
              'code' => $branch->code,
              'is_main' => $branch->is_main,
              'status' => $branch->status->value,
              'phone' => $branch->phone,
              'email' => $branch->email,
              'address' => $branch->address,
              'assigned_users' => $branch->users_count,
              'created' => $branch->created_at?->format('d M Y'),
              'updated' => $branch->updated_at?->format('d M Y'),
          ];
        @endphp
        <tr>
          <td><span class="branch-name">{{ $branch->name }}</span>@if ($branch->is_main)<span class="badge-status info">Main Branch</span>@endif</td>
          <td><span class="reference">{{ $branch->code }}</span></td>
          <td><span>{{ $branch->phone ?: '—' }}</span><small>{{ $branch->email ?: 'No email' }}</small></td>
          <td>{{ $branch->address }}</td>
          <td>{{ $branch->is_main ? 'Main Branch' : 'Branch' }}</td>
          <td><x-status-badge :status="$branch->status" :icon="false" /></td>
          <td class="table-actions">
            <span class="branch-actions">
              <button class="btn btn-outline-primary" type="button" data-branch-details="{{ json_encode($details, JSON_UNESCAPED_UNICODE) }}"
                title="View {{ $branch->name }}" aria-label="View {{ $branch->name }}"><i data-lucide="eye" aria-hidden="true"></i></button>
              <x-modal-button target="branch-edit" :record="$branch->id" :action="route('branches.update', $branch)"
                :values="['name' => $branch->name, 'code' => $branch->code, 'phone' => $branch->phone, 'email' => $branch->email, 'address' => $branch->address, 'status' => $branch->status->value, 'is_main' => $branch->is_main]"
                class="btn btn-outline-primary" title="Edit {{ $branch->name }}" aria-label="Edit {{ $branch->name }}"><i data-lucide="pencil" aria-hidden="true"></i></x-modal-button>
              @if ($blockedMessage)
                {{-- The server refuses this too; the button only saves a round trip, as on the frozen screen. --}}
                <button class="btn btn-danger" type="button" data-blocked-message="{{ $blockedMessage }}"
                  title="Deactivate {{ $branch->name }}" aria-label="Deactivate {{ $branch->name }}"><i data-lucide="circle-off" aria-hidden="true"></i></button>
              @elseif ($isActive)
                <x-confirm-form :action="route('branches.deactivate', $branch)" method="PATCH" title="Deactivate Branch?"
                  message="The branch will be unavailable for new operational activity. Historical transactions remain unchanged."
                  confirm-label="Deactivate" :label="'Deactivate '.$branch->name" class="btn btn-danger"><i data-lucide="circle-off" aria-hidden="true"></i></x-confirm-form>
              @else
                <x-confirm-form :action="route('branches.activate', $branch)" method="PATCH" title="Activate Branch?"
                  message="The branch will become available for operational context selection."
                  confirm-label="Activate" :label="'Activate '.$branch->name" class="btn btn-primary"><i data-lucide="circle-check" aria-hidden="true"></i></x-confirm-form>
              @endif
            </span>
          </td>
        </tr>
      @empty
        <tr>
          <td colspan="7">
            @if ($hasAnyBranch)
              <x-empty-state :card="false" icon="building-2" title="No branches match the selected filters." text="Try another search or reset the filters." />
            @else
              <x-empty-state :card="false" icon="building-2" title="No branches have been added yet." text="Add the first pharmacy location to begin.">
                <x-modal-button target="branch-add" class="btn btn-primary"><i data-lucide="plus" aria-hidden="true"></i>Add Branch</x-modal-button>
              </x-empty-state>
            @endif
          </td>
        </tr>
      @endforelse
    </x-table-card>
  </section>

  {{-- Add and Edit share the same fields. The Status box only displays; status changes through Activate / Deactivate. --}}
  <x-form-modal form="branch-add" title="Add Branch" :action="route('branches.store')" submit="Add Branch" size="lg">
    @include('administration.branches._fields', ['failedBranch' => null])
  </x-form-modal>

  <x-form-modal form="branch-edit" title="Edit Branch" method="PUT" update-route="branches.update" submit="Save Changes" size="lg">
    @include('administration.branches._fields', ['failedBranch' => $failedBranch])
  </x-form-modal>

  @push('modals')
    <div class="modal fade" id="branch-details" tabindex="-1" aria-labelledby="branch-details-title" aria-hidden="true">
      <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content app-modal-content">
          <div class="modal-header">
            <h2 class="modal-title h5" id="branch-details-title">Branch Details</h2>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
          </div>
          <div class="modal-body">
            <dl class="category-view-list">
              @foreach (['name' => 'Branch', 'code' => 'Code', 'type' => 'Type', 'status' => 'Status', 'phone' => 'Phone', 'email' => 'Email', 'address' => 'Address', 'assigned_users' => 'Assigned Users', 'created' => 'Created', 'updated' => 'Last Updated'] as $key => $label)
                <div class="category-view-item"><dt>{{ $label }}</dt><dd data-detail="{{ $key }}"></dd></div>
              @endforeach
            </dl>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            <button type="button" class="btn btn-outline-primary" data-branch-detail-edit><i data-lucide="pencil" aria-hidden="true"></i>Edit Branch</button>
          </div>
        </div>
      </div>
    </div>
  @endpush
@endsection
