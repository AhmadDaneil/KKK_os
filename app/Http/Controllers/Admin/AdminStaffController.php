<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\StaffAuditLog;
use App\Models\User;
use App\Services\Audit\RecordStaffAuditLogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AdminStaffController extends Controller
{
    public function index(Request $request): View
    {
        $query = User::query()->whereIn('role', User::STAFF_ROLES);

        if ($request->filled('role') && in_array($request->string('role')->toString(), User::STAFF_ROLES, true)) {
            $query->where('role', $request->string('role')->toString());
        }

        if ($request->filled('search')) {
            $search = $request->string('search')->trim()->toString();
            $query->where(fn ($builder) => $builder
                ->where('name', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%"));
        }

        $staffMembers = $query->orderByDesc('is_active')->orderBy('name')->paginate(15)->withQueryString();
        $recentAuditLogs = StaffAuditLog::query()
            ->with(['actor:id,name', 'target:id,name'])
            ->latest()
            ->limit(20)
            ->get();

        return view('admin.staff.index', compact('staffMembers', 'recentAuditLogs'));
    }

    public function store(Request $request, RecordStaffAuditLogService $auditLog): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'role' => ['required', Rule::in(User::STAFF_ROLES)],
            'password' => ['required', 'confirmed', Password::min(8)],
            'is_design_lead' => ['nullable', 'boolean'],
            'is_primary_production' => ['nullable', 'boolean'],
            'is_om_lead' => ['nullable', 'boolean'],
        ]);

        $data = $this->normaliseWorkflowRoles($request, $data, true);
        $staff = User::create($data + ['is_active' => true]);
        $this->ensureExclusiveWorkflowRoles($staff);
        $auditLog->record($request, 'STAFF_ACCOUNT_CREATED', $request->user(), $staff, [
            'role' => $staff->role,
            'is_om_lead' => $staff->is_om_lead,
        ]);

        return back()->with('admin_success', 'Staff account created successfully.');
    }

    public function update(Request $request, User $user, RecordStaffAuditLogService $auditLog): RedirectResponse
    {
        $this->ensureStaffUser($user);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'role' => ['required', Rule::in(User::STAFF_ROLES)],
            'is_active' => ['required', 'boolean'],
            'is_design_lead' => ['nullable', 'boolean'],
            'is_primary_production' => ['nullable', 'boolean'],
            'is_om_lead' => ['nullable', 'boolean'],
        ]);

        if ($request->user()->is($user) && ($data['role'] !== User::ROLE_ADMIN || ! $data['is_active'])) {
            throw ValidationException::withMessages([
                'is_active' => 'You cannot change the role or deactivate the admin account you are using.',
            ]);
        }

        if ($user->role === User::ROLE_ADMIN && ($data['role'] !== User::ROLE_ADMIN || ! $data['is_active'])) {
            $activeAdminCount = User::where('role', User::ROLE_ADMIN)->where('is_active', true)->count();

            if ($activeAdminCount <= 1) {
                throw ValidationException::withMessages([
                    'is_active' => 'At least one active admin account must be retained.',
                ]);
            }
        }

        $data = $this->normaliseWorkflowRoles($request, $data, (bool) $data['is_active']);
        $before = $user->only(['name', 'email', 'role', 'is_active', 'is_design_lead', 'is_primary_production', 'is_om_lead']);
        $user->update($data);
        $this->ensureExclusiveWorkflowRoles($user);
        $auditLog->record($request, 'STAFF_ACCOUNT_UPDATED', $request->user(), $user, [
            'before' => $before,
            'after' => $user->only(['name', 'email', 'role', 'is_active', 'is_design_lead', 'is_primary_production', 'is_om_lead']),
        ]);

        return back()->with('admin_success', 'Staff details updated successfully.');
    }

    public function updatePassword(Request $request, User $user, RecordStaffAuditLogService $auditLog): RedirectResponse
    {
        $this->ensureStaffUser($user);

        $data = $request->validate([
            'password' => ['required', 'confirmed', Password::min(8)],
        ]);

        $user->update(['password' => Hash::make($data['password'])]);
        $auditLog->record($request, 'STAFF_PASSWORD_RESET', $request->user(), $user);

        return back()->with('admin_success', "{$user->name}'s password has been reset.");
    }

    public function destroy(Request $request, User $user, RecordStaffAuditLogService $auditLog): RedirectResponse
    {
        $this->ensureStaffUser($user);

        if ($request->user()->is($user)) {
            throw ValidationException::withMessages([
                'delete_staff' => 'You cannot delete the admin account you are using.',
            ]);
        }

        if ($user->role === User::ROLE_ADMIN) {
            $adminCount = User::where('role', User::ROLE_ADMIN)->count();

            if ($adminCount <= 1) {
                throw ValidationException::withMessages([
                    'delete_staff' => 'At least one admin account must be retained.',
                ]);
            }
        }

        $staffName = $user->name;
        $staffSnapshot = $user->only(['id', 'name', 'email', 'role']);
        $auditLog->record($request, 'STAFF_ACCOUNT_DELETED', $request->user(), $user, [
            'deleted_staff' => $staffSnapshot,
        ]);
        $user->delete();

        return redirect()
            ->route('admin.staff.index')
            ->with('admin_success', "Account {$staffName} deleted. Its active jobs are now unassigned.");
    }

    private function ensureStaffUser(User $user): void
    {
        abort_unless(in_array($user->role, User::STAFF_ROLES, true), 404);
    }

    /** @param array<string, mixed> $data */
    private function normaliseWorkflowRoles(Request $request, array $data, bool $isActive): array
    {
        $data['is_design_lead'] = $isActive
            && in_array($data['role'], User::DESIGNER_ROLES, true)
            && $request->boolean('is_design_lead');
        $data['is_primary_production'] = $isActive
            && $data['role'] === User::ROLE_PRODUCTION
            && $request->boolean('is_primary_production');

        $data['is_om_lead'] = $isActive
            && $data['role'] === User::ROLE_OM
            && $request->boolean('is_om_lead');

        return $data;
    }

    private function ensureExclusiveWorkflowRoles(User $staff): void
    {
        if ($staff->is_om_lead) {
            User::query()
                ->where('role', User::ROLE_OM)
                ->where('id', '!=', $staff->id)
                ->update(['is_om_lead' => false]);
        }

        if ($staff->is_design_lead) {
            User::query()
                ->whereIn('role', User::DESIGNER_ROLES)
                ->where('id', '!=', $staff->id)
                ->update(['is_design_lead' => false]);
        }

        if ($staff->is_primary_production) {
            User::query()
                ->where('role', User::ROLE_PRODUCTION)
                ->where('id', '!=', $staff->id)
                ->update(['is_primary_production' => false]);
        }
    }
}
