<?php

namespace App\Http\Controllers\Admin;

use App\Admin\AdminAuditLogger;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateMailSettingRequest;
use App\Mail\CentralMailSettings;
use App\Models\MailSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Inertia\Inertia;
use Inertia\Response;

final class MailSettingController extends Controller
{
    public function edit(Request $request, CentralMailSettings $centralMail): Response
    {
        $this->authorizeAdmin($request);
        $settings = $centralMail->current();

        return Inertia::render('Admin/MailSettings/Edit', [
            'mail_settings' => [
                'enabled' => $settings?->enabled ?? false,
                'mailer' => $settings?->mailer ?? 'smtp',
                'host' => $settings?->host ?? config('mail.mailers.smtp.host'),
                'port' => $settings?->port ?? config('mail.mailers.smtp.port', 587),
                'scheme' => $settings?->scheme,
                'username' => $settings?->username,
                'has_password' => filled($settings?->password),
                'from_name' => $settings?->from_name ?? config('mail.from.name'),
                'from_address' => $settings?->from_address ?? config('mail.from.address'),
                'updated_at' => $settings?->updated_at?->toIso8601String(),
            ],
            'action' => route('admin.mail-settings.update'),
        ]);
    }

    public function update(
        UpdateMailSettingRequest $request,
        CentralMailSettings $centralMail,
        AdminAuditLogger $audit,
    ): RedirectResponse {
        $data = $request->validated();
        $settings = $centralMail->current() ?? new MailSetting;
        $attributes = [
            'enabled' => $request->boolean('enabled'),
            'mailer' => $data['mailer'],
            'host' => $data['host'] ?: null,
            'port' => $data['port'],
            'scheme' => $data['scheme'] ?: null,
            'username' => $data['username'] ?: null,
            'from_name' => $data['from_name'],
            'from_address' => $data['from_address'],
            'updated_by_user_id' => $request->user('admin')->getKey(),
        ];

        if (filled($data['password'] ?? null)) {
            $attributes['password'] = $data['password'];
        }

        $settings->fill($attributes)->save();
        $centralMail->apply();
        $audit->record($request, 'mail_settings.updated', $settings, metadata: [
            'enabled' => $settings->enabled,
            'host' => $settings->host,
            'from_address' => $settings->from_address,
        ]);
        Artisan::call('queue:restart');

        return back()->with('status', 'Central email settings updated successfully.');
    }

    private function authorizeAdmin(Request $request): void
    {
        abort_unless($request->user('admin')?->hasAdminPermission('mail.manage'), 403);
    }
}
