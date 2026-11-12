<?php

namespace App\Http\Controllers\Admin;

use App\Admin\AdminAuditLogger;
use App\Http\Controllers\Controller;
use App\Models\Dealer;
use App\Models\User;
use App\Support\AppLandingPage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

final class ImpersonationController extends Controller
{
    public function store(Request $request, Dealer $dealer, int $user, AdminAuditLogger $audit): RedirectResponse
    {
        $admin = $request->user('admin');
        abort_unless($admin?->hasAdminPermission('impersonate'), 403);

        $target = User::query()
            ->whereKey($user)
            ->where('dealer_id', $dealer->getKey())
            ->firstOrFail();

        abort_unless($target->canAccessApp(), 422, 'Only active dealer users can be impersonated.');

        $request->session()->put('impersonator_admin_id', $admin->getKey());
        $request->session()->put('impersonated_user_id', $target->getKey());
        $request->session()->forget('password_hash_web');
        Auth::guard('web')->login($target);

        $audit->record($request, 'impersonation.started', $target, $dealer, [
            'target_name' => $target->name,
            'target_email' => $target->email,
        ]);

        return redirect()->to(AppLandingPage::url($target))
            ->with('status', "You are now viewing H2O as {$target->name}.");
    }

    public function destroy(Request $request, AdminAuditLogger $audit): RedirectResponse
    {
        $admin = Auth::guard('admin')->user();
        $target = Auth::guard('web')->user();

        abort_unless(
            $admin
            && $target
            && (int) $request->session()->get('impersonator_admin_id') === (int) $admin->getKey(),
            403,
        );

        $audit->record($request, 'impersonation.stopped', $target, $target->dealer, [
            'target_name' => $target->name,
        ]);

        Auth::guard('web')->logout();
        $request->session()->forget(['impersonator_admin_id', 'impersonated_user_id', 'password_hash_web']);

        return redirect()->route('admin.dealers.edit', $target->dealer_id)
            ->with('status', 'Impersonation ended.');
    }
}
