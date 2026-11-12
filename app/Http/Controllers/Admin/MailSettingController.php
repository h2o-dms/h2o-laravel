<?php

namespace App\Http\Controllers\Admin;

use App\Admin\AdminAuditLogger;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateMailSettingRequest;
use App\Mail\CentralMailSettings;
use App\Mail\DealerWelcomeMail;
use App\Mail\EmailMessage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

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
            'dealer_welcome_template' => DealerWelcomeMail::template($settings),
            'dealer_welcome_action' => route('admin.mail-settings.dealer-welcome.update'),
            'dealer_welcome_preview' => route('admin.mail-settings.dealer-welcome.preview'),
        ]);
    }

    public function update(
        UpdateMailSettingRequest $request,
        CentralMailSettings $centralMail,
        AdminAuditLogger $audit,
    ): RedirectResponse {
        $data = $request->validated();
        $settings = $centralMail->editable();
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

    public function updateDealerWelcome(Request $request, CentralMailSettings $centralMail, AdminAuditLogger $audit): RedirectResponse
    {
        $this->authorizeAdmin($request);
        $template = $request->validate([
            'subject' => ['required', 'string', 'max:255', 'not_regex:/[\r\n]/'],
            'body' => ['required', 'string', 'max:10000'],
        ]);
        $template['body'] = EmailMessage::content($template['body'], 'body');
        $settings = $centralMail->editable();
        $settings->update(['dealer_welcome_template' => $template]);
        $audit->record($request, 'mail_settings.dealer_welcome_updated', $settings);

        return back()->with('status', 'Dealer welcome email updated.');
    }

    public function previewDealerWelcome(Request $request): HttpResponse
    {
        $this->authorizeAdmin($request);
        $mail = new DealerWelcomeMail('Example Motors', 'Jordan Murphy', 'administrator@example.test', 'ExamplePassword123');

        return response($mail->render())->withHeaders([
            'Cache-Control' => 'no-store',
            'Content-Security-Policy' => "sandbox; default-src 'none'; style-src 'unsafe-inline'; base-uri 'none'; form-action 'none'",
        ]);
    }

    private function authorizeAdmin(Request $request): void
    {
        abort_unless($request->user('admin')?->hasAdminPermission('mail.manage'), 403);
    }
}
