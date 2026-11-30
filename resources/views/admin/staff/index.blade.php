@extends('admin.layouts.app')

@section('title', 'Staff & Access')
@section('heading', 'Staff & Access')

@section('content')
    @php
        $roleLabels = [
            'ADMIN' => 'Admin',
            'OPERATION_MANAGEMENT' => 'OM (Packing & Order Fulfilment)',
            'CUSTOMER_SERVICE' => 'Customer Service',
            'DESIGNER' => 'Designer',
            'DIGITAL_DESIGNER' => 'Digital Designer',
            'PRODUCTION' => 'Production Staff',
        ];
    @endphp

    <style>
        .admin-workflow-options { display:flex; grid-column:1 / -1; flex-wrap:wrap; gap:10px; }
        .admin-workflow-option { display:flex !important; min-width:245px; margin:0 !important; padding:10px 12px; align-items:center; gap:10px; border:1px solid #d8cba9; border-radius:9px; background:#fffdf8; cursor:pointer; }
        .admin-workflow-option input { width:18px !important; min-width:18px; min-height:18px !important; margin:0; accent-color:#89631d; }
        .admin-workflow-option span { display:grid; gap:2px; }
        .admin-workflow-option strong { color:#28362e; font-size:12px; }
        .admin-workflow-option small { color:#69746f; font-size:10px; line-height:1.35; }
        .admin-workflow-option:hover { border-color:#b9852c; background:#fff9ea; }
        .admin-workflow-option[hidden] { display:none !important; }
    </style>

    <section class="admin-page-intro">
        <div><p class="admin-eyebrow">Access Control</p><h2>Manage staff accounts and departments</h2><p>Deactivate accounts to suspend access, or delete accounts that are no longer needed. Existing work records are retained.</p></div>
        <a href="#create-staff" class="admin-button admin-button-primary admin-staff-create-cta">+ Add Staff</a>
    </section>

    <section class="admin-panel">
        <div class="admin-panel-heading">
            <div><p class="admin-eyebrow">Security Audit</p><h2>Recent account activity</h2></div>
        </div>
        <div class="admin-table-wrap">
            <table class="admin-table">
                <thead><tr><th>Time</th><th>Activity</th><th>Actor</th><th>Related Account</th><th>IP Address</th></tr></thead>
                <tbody>
                    @forelse ($recentAuditLogs as $auditLog)
                        <tr>
                            <td>{{ $auditLog->created_at->timezone(config('app.display_timezone'))->format('d/m/Y, H:i') }}</td>
                            <td>{{ str($auditLog->event_type)->replace('_', ' ')->title() }}</td>
                            <td>{{ $auditLog->actor?->name ?? 'System / Unknown' }}</td>
                            <td>{{ $auditLog->target?->name ?? ($auditLog->metadata['email'] ?? '-') }}</td>
                            <td>{{ $auditLog->ip_address ?: '-' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5">No security records yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <section class="admin-panel" id="create-staff">
        <div class="admin-panel-heading"><div><p class="admin-eyebrow">New Account</p><h2>Add Staff</h2></div></div>
        <form class="admin-form admin-create-form" method="POST" action="{{ route('admin.staff.store') }}" data-staff-workflow-form>
            @csrf
            <div><label for="new-name">Full Name</label><input id="new-name" name="name" value="{{ old('name') }}" placeholder="Example: Nur Aisyah" required></div>
            <div><label for="new-email">Email</label><input id="new-email" type="email" name="email" value="{{ old('email') }}" placeholder="Example: aisyah@kkk.local" required></div>
            <div><label for="new-role">Department / Role</label><select id="new-role" name="role" required data-workflow-role-select>@foreach ($roleLabels as $value => $label)<option value="{{ $value }}" @selected(old('role') === $value)>{{ $label }}</option>@endforeach</select></div>
            <div class="admin-workflow-options">
                <label class="admin-workflow-option" data-workflow-role="{{ implode(',', \App\Models\User::DESIGNER_ROLES) }}"><input type="checkbox" name="is_design_lead" value="1" @checked(old('is_design_lead'))><span><strong>Lead Designer</strong><small>Receive design tasks automatically</small></span></label>
                <label class="admin-workflow-option" data-workflow-role="PRODUCTION"><input type="checkbox" name="is_primary_production" value="1" @checked(old('is_primary_production'))><span><strong>Lead Production Staff</strong><small>Receive printing tasks automatically</small></span></label>
                <label class="admin-workflow-option" data-workflow-role="OPERATION_MANAGEMENT"><input type="checkbox" name="is_om_lead" value="1" @checked(old('is_om_lead'))><span><strong>OM Leader</strong><small>Receive packing and fulfilment tasks automatically</small></span></label>
            </div>
            <div><label for="new-password">Temporary Password</label><input id="new-password" type="password" name="password" minlength="8" required></div>
            <div><label for="new-password-confirmation">Repeat Password</label><input id="new-password-confirmation" type="password" name="password_confirmation" minlength="8" required></div>
            <div class="admin-form-submit"><button class="admin-button admin-button-primary admin-staff-create-submit" type="submit">Create Account</button></div>
        </form>
    </section>

    <section class="admin-panel">
        <div class="admin-panel-heading"><div><p class="admin-eyebrow">Directory</p><h2>Staff Directory</h2></div></div>
        <form class="admin-filter" method="GET" action="{{ route('admin.staff.index') }}" data-live-search data-live-search-list="admin-staff-list" data-live-search-pagination="admin-staff-pagination">
            <input name="search" value="{{ request('search') }}" placeholder="Search name or email">
            <select name="role"><option value="">All departments</option>@foreach ($roleLabels as $value => $label)<option value="{{ $value }}" @selected(request('role') === $value)>{{ $label }}</option>@endforeach</select>
            <button class="admin-button admin-button-secondary" type="submit">Filter</button>
            @if (request()->hasAny(['search', 'role']))<a href="{{ route('admin.staff.index') }}">Reset</a>@endif
        </form>

        <div id="admin-staff-list" class="admin-staff-list">
            @forelse ($staffMembers as $staff)
                <article class="admin-staff-card" @if (! $staff->is_active) data-inactive @endif>
                    <header><div class="admin-staff-identity"><span>{{ strtoupper(substr($staff->name, 0, 1)) }}</span><div><h3>{{ $staff->name }}</h3><p>{{ $staff->email }}</p></div></div><span class="admin-account-status">{{ $staff->is_active ? 'Active' : 'Inactive' }}</span></header>

                    <details>
                        <summary>Manage Account</summary>
                        <form class="admin-form admin-edit-form" method="POST" action="{{ route('admin.staff.update', $staff) }}" data-staff-workflow-form>
                            @csrf @method('PUT')
                            <div><label>Full Name</label><input name="name" value="{{ $staff->name }}" required></div>
                            <div><label>Email</label><input type="email" name="email" value="{{ $staff->email }}" required></div>
                            <div><label>Department / Role</label><select name="role" data-workflow-role-select @disabled(auth()->user()->is($staff))>@foreach ($roleLabels as $value => $label)<option value="{{ $value }}" @selected($staff->role === $value)>{{ $label }}</option>@endforeach</select>@if (auth()->user()->is($staff))<input type="hidden" name="role" value="ADMIN">@endif</div>
                            <div><label>Account Status</label><select name="is_active" @disabled(auth()->user()->is($staff))><option value="1" @selected($staff->is_active)>Active</option><option value="0" @selected(! $staff->is_active)>Inactive</option></select>@if (auth()->user()->is($staff))<input type="hidden" name="is_active" value="1">@endif</div>
                            <div class="admin-workflow-options">
                                <label class="admin-workflow-option" data-workflow-role="{{ implode(',', \App\Models\User::DESIGNER_ROLES) }}"><input type="checkbox" name="is_design_lead" value="1" @checked($staff->is_design_lead)><span><strong>Lead Designer</strong><small>Receive design tasks automatically</small></span></label>
                                <label class="admin-workflow-option" data-workflow-role="PRODUCTION"><input type="checkbox" name="is_primary_production" value="1" @checked($staff->is_primary_production)><span><strong>Lead Production Staff</strong><small>Receive printing tasks automatically</small></span></label>
                                <label class="admin-workflow-option" data-workflow-role="OPERATION_MANAGEMENT"><input type="checkbox" name="is_om_lead" value="1" @checked($staff->is_om_lead)><span><strong>OM Leader</strong><small>Receive packing and fulfilment tasks automatically</small></span></label>
                            </div>
                            <div class="admin-form-submit"><button class="admin-button admin-button-primary admin-action-hover" type="submit">Save Changes</button></div>
                        </form>

                        <form class="admin-password-form" method="POST" action="{{ route('admin.staff.password.update', $staff) }}">
                            @csrf @method('PUT')
                            <strong>Reset Password</strong>
                            <input type="password" name="password" placeholder="New password (minimum 8 characters)" minlength="8" required>
                            <input type="password" name="password_confirmation" placeholder="Repeat new password" minlength="8" required>
                            <button class="admin-button admin-button-secondary admin-action-hover" type="submit">Reset</button>
                        </form>

                        @unless (auth()->user()->is($staff))
                            <form class="admin-delete-form" method="POST" action="{{ route('admin.staff.destroy', $staff) }}" onsubmit="return confirm('Are you sure you want to delete this account?');">
                                @csrf @method('DELETE')
                                <div>
                                    <strong>Delete Account</strong>
                                    <small>Operational records are retained, but this user will no longer be able to log in.</small>
                                </div>
                                <button class="admin-button admin-button-danger admin-action-hover admin-action-hover-danger" type="submit">Delete Account</button>
                            </form>
                        @endunless
                    </details>
                </article>
            @empty
                <p class="admin-empty">No staff accounts match your search.</p>
            @endforelse
        </div>

        <div id="admin-staff-pagination">{{ $staffMembers->links() }}</div>
    </section>
@endsection

@push('scripts')
<script>
    document.querySelectorAll('[data-staff-workflow-form]').forEach(function (form) {
        const role = form.querySelector('[data-workflow-role-select]');
        const options = form.querySelectorAll('[data-workflow-role]');

        function syncWorkflowOptions() {
            options.forEach(function (option) {
                const isRelevant = role && option.dataset.workflowRole.split(',').includes(role.value);
                option.hidden = !isRelevant;
                option.querySelector('input').disabled = !isRelevant;
            });
        }

        role?.addEventListener('change', syncWorkflowOptions);
        syncWorkflowOptions();
    });
</script>
@endpush
