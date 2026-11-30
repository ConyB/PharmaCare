@extends('layouts.app')
@section('title', 'Users & Staff')

@push('styles')
  <link rel="stylesheet" href="{{ asset('assets/css/users.css') }}">
@endpush
@push('scripts')
  <script src="{{ asset('assets/js/user-details.js') }}"></script>
  <script src="{{ asset('assets/js/user-form.js') }}"></script>
@endpush

{{-- $users: paginator (with role and branch). $roles / $branches: the filter options. $selectedRole / $selectedBranch:
     'all' or the chosen value. $filtersActive: whether a filter really narrows the list (decides Reset Filters).
     $failedUser: the saved record of a failed Edit, so the reopened modal shows its real status. --}}
@section('content')
  @php
    $roleOptions = $roles->mapWithKeys(fn ($role) => [$role->code->value => $role->name])->all();
    $branchOptions = $branches->where('status', \App\Enums\RecordStatus::Active)->mapWithKeys(fn ($branch) => [$branch->id => $branch->name])->all();
  @endphp
  <section class="users-page">
    <x-page-header class="users-header" title="Users & Staff" subtitle="Manage pharmacy staff accounts, roles and branch assignments."
      :crumbs="[['label' => 'Administration'], ['label' => 'Users & Staff']]">
      <x-modal-button target="user-add" class="btn btn-primary" data-testid="user-add"><i data-lucide="user-plus" aria-hidden="true"></i>Add User</x-modal-button>
    </x-page-header>

    <x-filter-bar class="user-filters" :action="route('users.index')" placeholder="Search name, email or username" label="User filters"
      search-label="Search users" :statuses="false" :active="$filtersActive">
      <div class="filter-control">
        <label class="form-label" for="filterRole">Role</label>
        <select class="form-select" id="filterRole" name="role" data-auto-submit>
          <option value="all">All Roles</option>
          @foreach ($roles as $role)
            <option value="{{ $role->code->value }}" @selected($selectedRole === $role->code->value)>{{ $role->name }}</option>
          @endforeach
        </select>
      </div>
      <div class="filter-control">
        <label class="form-label" for="filterBranch">Branch</label>
        <select class="form-select" id="filterBranch" name="branch" data-auto-submit>
          <option value="all">All Branches</option>
          @foreach ($branches as $branch)
            <option value="{{ $branch->id }}" @selected($selectedBranch === $branch->id)>{{ $branch->name }}</option>
          @endforeach
        </select>
      </div>
      <div class="filter-control">
        <label class="form-label" for="filterStatus">Status</label>
        <select class="form-select" id="filterStatus" name="status" data-auto-submit>
          <option value="all">All Statuses</option>
          @foreach (\App\Enums\RecordStatus::cases() as $option)
            <option value="{{ $option->value }}" @selected(\App\Support\ListFilter::status() === $option)>{{ $option->value }}</option>
          @endforeach
        </select>
      </div>
    </x-filter-bar>

    <x-table-card class="users-table" :paginator="$users" label="users">
      <x-slot:head>
        <tr><th>User</th><th>Role</th><th>Branch</th><th>Phone</th><th>Status</th><th class="table-actions">Actions</th></tr>
      </x-slot:head>

      @forelse ($users as $user)
        @php
          $isActive = $user->status === \App\Enums\RecordStatus::Active;
          $blockedMessage = match (true) {
              $isActive && $user->is(auth()->user()) => 'You cannot deactivate your current account.',
              ! $isActive && ! $user->isAdministrator() && ! array_key_exists((int) $user->branch_id, $branchOptions) => 'Assign an active branch before activating this user.',
              default => null,
          };
          $branchText = $user->isAdministrator() ? 'Organization-wide' : ($user->branch?->name ?? 'Assignment required');
          $details = [
              'id' => $user->id,
              'name' => $user->name,
              'email' => $user->email,
              'phone' => $user->phone,
              'username' => $user->username,
              'role' => $user->role->name,
              'branch' => $branchText,
              'status' => $user->status->value,
              'created' => $user->created_at?->format('d M Y'),
              'updated' => $user->updated_at?->format('d M Y'),
          ];
        @endphp
        <tr>
          <td><strong class="user-name">{{ $user->name }}</strong><small>{{ $user->email }}@if ($user->username) · {{ '@'.$user->username }}@endif</small></td>
          <td><span class="badge-status info">{{ $user->role->name }}</span></td>
          <td>{{ $branchText }}</td>
          <td>{{ $user->phone ?: '—' }}</td>
          <td><x-status-badge :status="$user->status" :icon="false" /></td>
          <td class="table-actions">
            <span class="user-actions">
              <button class="btn btn-outline-primary" type="button" data-user-details="{{ json_encode($details, JSON_UNESCAPED_UNICODE) }}"
                title="View {{ $user->name }}" aria-label="View {{ $user->name }}"><i data-lucide="eye" aria-hidden="true"></i></button>
              {{-- Only an active branch is an option in the form, so a staff user on an inactive or missing branch starts on "Select active branch". --}}
              <x-modal-button target="user-edit" :record="$user->id" :action="route('users.update', $user)"
                :values="['name' => $user->name, 'email' => $user->email, 'phone' => $user->phone, 'username' => $user->username, 'role' => $user->role->code->value, 'branch_id' => array_key_exists((int) $user->branch_id, $branchOptions) ? $user->branch_id : null, 'status' => $user->status->value]"
                class="btn btn-outline-primary" title="Edit {{ $user->name }}" aria-label="Edit {{ $user->name }}"><i data-lucide="pencil" aria-hidden="true"></i></x-modal-button>
              @if ($blockedMessage)
                {{-- The server refuses this too; the button only saves a round trip, as on the frozen screen. --}}
                <button class="btn {{ $isActive ? 'btn-danger' : 'btn-primary' }}" type="button" data-blocked-message="{{ $blockedMessage }}"
                  title="{{ $isActive ? 'Deactivate' : 'Activate' }} {{ $user->name }}" aria-label="{{ $isActive ? 'Deactivate' : 'Activate' }} {{ $user->name }}"><i data-lucide="{{ $isActive ? 'circle-off' : 'circle-check' }}" aria-hidden="true"></i></button>
              @elseif ($isActive)
                <x-confirm-form :action="route('users.deactivate', $user)" method="PATCH" title="Deactivate User?"
                  message="This account will no longer be able to sign in. Historical transactions remain unchanged."
                  confirm-label="Deactivate" :label="'Deactivate '.$user->name" class="btn btn-danger"><i data-lucide="circle-off" aria-hidden="true"></i></x-confirm-form>
              @else
                <x-confirm-form :action="route('users.activate', $user)" method="PATCH" title="Activate User?"
                  message="This account will be able to sign in again."
                  confirm-label="Activate" :label="'Activate '.$user->name" class="btn btn-primary"><i data-lucide="circle-check" aria-hidden="true"></i></x-confirm-form>
              @endif
            </span>
          </td>
        </tr>
      @empty
        <tr>
          <td colspan="6">
            <x-empty-state :card="false" icon="users-round" title="No users match the selected filters." text="Reset filters or add a staff account." />
          </td>
        </tr>
      @endforelse
    </x-table-card>
  </section>

  {{-- Add and Edit share the same fields. On Edit the Status box only displays; status changes through Activate / Deactivate. --}}
  <x-form-modal form="user-add" title="Add User" :action="route('users.store')" submit="Add User" size="lg">
    @include('administration.users._fields', ['formName' => 'user-add', 'mode' => 'add', 'failedUser' => null])
  </x-form-modal>

  <x-form-modal form="user-edit" title="Edit User" method="PUT" update-route="users.update" submit="Save Changes" size="lg">
    @include('administration.users._fields', ['formName' => 'user-edit', 'mode' => 'edit', 'failedUser' => $failedUser])
  </x-form-modal>

  @push('modals')
    <div class="modal fade" id="user-details" tabindex="-1" aria-labelledby="user-details-title" aria-hidden="true">
      <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content app-modal-content">
          <div class="modal-header">
            <h2 class="modal-title h5" id="user-details-title">User Details</h2>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
          </div>
          <div class="modal-body">
            <dl class="category-view-list">
              @foreach (['name' => 'Name', 'email' => 'Email', 'phone' => 'Phone', 'username' => 'Username', 'role' => 'Role', 'branch' => 'Branch Assignment', 'status' => 'Status', 'created' => 'Created', 'updated' => 'Last Updated'] as $key => $label)
                <div class="category-view-item"><dt>{{ $label }}</dt><dd data-detail="{{ $key }}"></dd></div>
              @endforeach
            </dl>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            <button type="button" class="btn btn-outline-primary" data-user-detail-edit><i data-lucide="pencil" aria-hidden="true"></i>Edit User</button>
          </div>
        </div>
      </div>
    </div>
  @endpush
@endsection
