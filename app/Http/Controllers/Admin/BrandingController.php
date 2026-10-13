<?php

namespace App\Http\Controllers\Admin;

use App\Admin\AdminAuditLogger;
use App\Branding\NavigationIcons;
use App\Http\Controllers\Controller;
use App\Http\Requests\Branding\UploadNavigationIconRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class BrandingController extends Controller
{
    public function edit(Request $request, NavigationIcons $icons): Response
    {
        abort_unless($request->user('admin')?->hasAdminPermission('branding.manage'), 403);

        return Inertia::render('Admin/Branding/Edit', [
            'icon_url' => $icons->url(),
            'store_url' => route('admin.branding.store'),
            'delete_url' => route('admin.branding.destroy'),
        ]);
    }

    public function store(UploadNavigationIconRequest $request, NavigationIcons $icons, AdminAuditLogger $audit): RedirectResponse
    {
        $icons->replace($request->file('file'));
        $audit->record($request, 'branding.icon_updated');

        return back()->with('status', 'System icon updated successfully.');
    }

    public function destroy(Request $request, NavigationIcons $icons, AdminAuditLogger $audit): RedirectResponse
    {
        abort_unless($request->user('admin')?->hasAdminPermission('branding.manage'), 403);
        $icons->replace(null);
        $audit->record($request, 'branding.icon_removed');

        return back()->with('status', 'System icon removed successfully.');
    }
}
