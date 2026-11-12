<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\User;
use App\Support\AppLandingPage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AuthenticatedSessionController extends Controller
{
    public function createApp(): Response
    {
        return $this->loginView(
            title: 'Dealer Login',
            heading: 'Sign in to the dealer app',
            action: route('login.store'),
            emailHint: '',
            alternateUrl: route('admin.login'),
            alternateLabel: 'Open backoffice login',
            area: 'app',
        );
    }

    public function storeApp(LoginRequest $request): RedirectResponse
    {
        return $this->authenticate($request, guard: 'web', scope: 'app', redirectTo: null);
    }

    public function destroyApp(Request $request): RedirectResponse
    {
        return $this->logout($request, guard: 'web', redirectTo: route('login'));
    }

    public function createAdmin(): Response
    {
        return $this->loginView(
            title: 'Admin Login',
            heading: 'Sign in to the backoffice',
            action: route('admin.login.store'),
            emailHint: '',
            alternateUrl: route('login'),
            alternateLabel: 'Open dealer login',
            area: 'admin',
        );
    }

    public function storeAdmin(LoginRequest $request): RedirectResponse
    {
        return $this->authenticate($request, guard: 'admin', scope: 'admin', redirectTo: route('admin.dashboard'));
    }

    public function destroyAdmin(Request $request): RedirectResponse
    {
        $user = Auth::guard('admin')->user();

        if ($user instanceof User) {
            $user->forceFill([
                'admin_login_hash' => null,
                'admin_date' => null,
            ])->save();
        }

        return $this->logout($request, guard: 'admin', redirectTo: route('admin.login'));
    }

    private function authenticate(LoginRequest $request, string $guard, string $scope, ?string $redirectTo): RedirectResponse
    {
        if (! Auth::guard($guard)->attempt($request->credentials($scope))) {
            throw ValidationException::withMessages([
                'email' => 'The provided credentials do not match this login area.',
            ]);
        }

        $request->session()->regenerate();

        $user = Auth::guard($guard)->user();

        $this->syncLegacyLoginState($user, $scope, $request);

        if ($scope === 'app') {
            $request->session()->forget(['impersonator_admin_id', 'impersonated_user_id']);
            if ($user->getAuthPassword()) {
                $request->session()->put('password_hash_web', Auth::guard('web')->hashPasswordForCookie($user->getAuthPassword()));
            }
            if ($user->password_reset_required) {
                return redirect()->route('app.profile.password.change');
            }
        }

        return redirect()->intended($redirectTo ?? AppLandingPage::url($user));
    }

    private function logout(Request $request, string $guard, string $redirectTo): RedirectResponse
    {
        Auth::guard($guard)->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->to($redirectTo);
    }

    private function syncLegacyLoginState(User $user, string $scope, Request $request): void
    {
        if ($scope === 'admin') {
            $user->forceFill([
                'admin_ip_address' => $request->ip(),
                'admin_date' => now(),
                'admin_login_hash' => $user->generateAdminLoginHash(
                    sessionId: $request->session()->getId(),
                    userAgent: $request->userAgent(),
                ),
            ])->save();

            return;
        }

        $user->forceFill([
            'ip_address' => $request->ip(),
            'date' => now(),
        ])->save();
    }

    private function loginView(
        string $title,
        string $heading,
        string $action,
        string $emailHint,
        string $alternateUrl,
        string $alternateLabel,
        string $area,
    ): Response {
        return Inertia::render('Auth/Login', [
            'title' => $title,
            'heading' => $heading,
            'action' => $action,
            'emailHint' => $emailHint,
            'alternateUrl' => $alternateUrl,
            'alternateLabel' => $alternateLabel,
            'area' => $area,
        ]);
    }
}
