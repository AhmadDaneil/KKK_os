<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Notifications\AdminResetPassword;
use App\Services\Audit\RecordStaffAuditLogService;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Events\PasswordResetLinkSent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\View\View;
use Throwable;

class AdminPasswordResetController extends Controller
{
    public function createRequest(): View|RedirectResponse
    {
        if (Auth::guard('admin')->user()?->isAdmin()) {
            return redirect()->route('admin.dashboard');
        }

        return view('admin.auth.forgot-password');
    }

    public function storeRequest(Request $request, RecordStaffAuditLogService $auditLog): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
        ]);

        $mailer = config('mail.admin_password_reset_mailer');
        $transport = is_string($mailer) ? config("mail.mailers.{$mailer}.transport") : null;

        if (! is_string($transport) || in_array($transport, ['log', 'array', 'failover', 'roundrobin'], true)) {
            return back()->withErrors(['email' => 'Password reset email delivery is currently unavailable. Please contact your administrator.']);
        }

        $admin = User::query()->where('email', $data['email'])->first();

        if ($admin?->isAdmin()) {
            try {
                $status = Password::broker('users')->sendResetLink(
                    ['email' => $admin->email],
                    function (User $user, string $token): void {
                        $user->notify(new AdminResetPassword($token));
                        event(new PasswordResetLinkSent($user));
                    },
                );

            } catch (Throwable $exception) {
                Log::warning('Admin password reset delivery failed.', ['exception_type' => $exception::class]);
                $status = null;
            }

            if ($status === Password::RESET_LINK_SENT) {
                $auditLog->record($request, 'ADMIN_PASSWORD_RESET_LINK_SENT', target: $admin);
            }
        }

        return back()->with('status', 'If that email belongs to an active admin, a reset link should arrive shortly. Contact your administrator if it does not arrive.');
    }

    public function createReset(Request $request, string $token): View|RedirectResponse
    {
        if (Auth::guard('admin')->user()?->isAdmin()) {
            return redirect()->route('admin.dashboard');
        }

        return view('admin.auth.reset-password', [
            'email' => $request->string('email')->toString(),
            'token' => $token,
        ]);
    }

    public function storeReset(Request $request, RecordStaffAuditLogService $auditLog): RedirectResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', PasswordRule::min(8)],
        ]);

        $admin = User::query()->where('email', $data['email'])->first();

        if (! $admin?->isAdmin()) {
            return back()
                ->withInput($request->only('email'))
                ->withErrors(['email' => 'The reset link is invalid or has expired.']);
        }

        $status = Password::broker('users')->reset($data, function (User $user, string $password) use ($request, $auditLog): void {
            $user->forceFill([
                'password' => Hash::make($password),
                'remember_token' => null,
            ])->save();

            event(new PasswordReset($user));
            $auditLog->record($request, 'ADMIN_PASSWORD_RESET', target: $user);
        });

        if ($status !== Password::PASSWORD_RESET) {
            return back()
                ->withInput($request->only('email'))
                ->withErrors(['email' => 'The reset link is invalid or has expired.']);
        }

        return redirect()
            ->route('admin.login')
            ->with('status', 'The admin password has been reset. Please log in.');
    }
}
