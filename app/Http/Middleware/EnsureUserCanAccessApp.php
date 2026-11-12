<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserCanAccessApp
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        abort_unless($user && method_exists($user, 'canAccessApp') && $user->canAccessApp(), 403);

        if ($user->password_reset_required && ! $request->routeIs('app.profile.password.change', 'app.profile.password', 'app.impersonation.stop')) {
            $admin = Auth::guard('admin')->user();
            $impersonating = $admin?->hasAdminPermission('impersonate')
                && (int) $request->session()->get('impersonator_admin_id') === (int) $admin->getKey()
                && (int) $request->session()->get('impersonated_user_id') === (int) $user->getKey();
            if (! $impersonating) {
                abort_if($request->expectsJson(), 403, 'Change your temporary password to continue.');

                return redirect()->route('app.profile.password.change');
            }
        }

        return $next($request);
    }
}
