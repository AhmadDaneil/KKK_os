<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsurePortalSessionIsolation
{
    /**
     * Keep an authenticated staff session out of the admin portal.
     */
    public function handle(Request $request, Closure $next, string $portal): Response
    {
        abort_unless(in_array($portal, ['admin', 'staff'], true), 404);

        if ($portal === 'staff' && Auth::guard('staff')->check()) {
            Auth::guard('admin')->logout();

            return $next($request);
        }

        if ($portal === 'admin' && Auth::guard('staff')->check()) {
            Auth::guard('admin')->logout();

            return redirect()->route('staff.dashboard');
        }

        return $next($request);
    }
}
