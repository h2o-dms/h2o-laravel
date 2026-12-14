<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Http\Requests\EmailTemplates\SaveEmailTemplateRequest;
use App\Models\EmailTemplate;
use App\Tenancy\DealerContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class EmailTemplateController extends Controller
{
    private const PLACEHOLDERS = [
        '[DEALER]', '[ADDRESS]', '[CONTACT NUMBER]', '[NAME]', '[FIRST NAME]', '[EMAIL]', '[USERNAME]',
        '[DATE]', '[TIME]', '[JOBCARD]', '[JOBDATE]', '[REGISTRATION]', '[MAKE]', '[MODEL]', '[SALEDATE]',
        '[INVOICE NUMBER]', '[SALESPERSON]', '[REGISTRATION NUMBER]', '[DATE BOOKED IN]', '[TIME BOOKED IN]',
    ];

    private const DEPARTMENTS = [
        'Job Card Estimate', 'Job Card Invoice', 'Service Invoice', 'Repairs Quote', 'Sales Invoice',
        'Parts Invoice', 'Parts Quote', 'Sales Parts Invoice', 'Car Sales Invoice', 'Lead Quote',
        'Workshop Booking',
    ];

    public function index(): Response
    {
        Gate::authorize('viewAny', EmailTemplate::class);

        return Inertia::render('App/EmailTemplates/Index', [
            'email_templates' => EmailTemplate::query()->forCurrentDealer()->where('status', '!=', 'deleted')
                ->orderByRaw("status = 'active' desc")->orderBy('name')->orderBy('subject')->get()
                ->map(fn (EmailTemplate $template): array => $this->data($template)),
            'create_url' => route('app.email-templates.create'),
        ]);
    }

    public function create(DealerContext $dealerContext): Response
    {
        Gate::authorize('create', EmailTemplate::class);

        return $this->formResponse('create', null, $dealerContext->id());
    }

    public function store(SaveEmailTemplateRequest $request, DealerContext $dealerContext): RedirectResponse
    {
        $template = EmailTemplate::query()->create([
            ...$request->safe()->only(['name', 'subject', 'content', 'channel']),
            'reply_address' => $request->validated('reply_address') ?: null,
            'alias' => $request->validated('alias') ?: null,
            'dealer_id' => $dealerContext->id(),
            'status' => 'active',
        ]);

        return redirect()->route('app.email-templates.edit', $template)->with('status', 'Email template created successfully.');
    }

    public function edit(int $emailTemplate, DealerContext $dealerContext): Response
    {
        $template = $this->findTemplate($emailTemplate);
        Gate::authorize('view', $template);

        return $this->formResponse('edit', $template, $dealerContext->id());
    }

    public function update(SaveEmailTemplateRequest $request, int $emailTemplate): RedirectResponse
    {
        $template = $this->findTemplate($emailTemplate);
        Gate::authorize('update', $template);
        $template->update([
            ...$request->safe()->only(['name', 'subject', 'content', 'channel']),
            'reply_address' => $request->validated('reply_address') ?: null,
            'alias' => $request->validated('alias') ?: null,
        ]);

        return back()->with('status', 'Email template updated successfully.');
    }

    public function archive(int $emailTemplate): RedirectResponse
    {
        $template = $this->findTemplate($emailTemplate);
        Gate::authorize('archive', $template);
        $template->update(['status' => 'archived']);

        return redirect()->route('app.email-templates.index')->with('status', 'Email template archived.');
    }

    public function restore(int $emailTemplate): RedirectResponse
    {
        $template = $this->findTemplate($emailTemplate);
        Gate::authorize('restore', $template);

        if ($template->alias && EmailTemplate::query()->where('dealer_id', $template->dealer_id)->where('status', 'active')
            ->whereKeyNot($template->getKey())->whereRaw('LOWER(alias) = ?', [mb_strtolower($template->alias)])->exists()) {
            throw ValidationException::withMessages(['alias' => 'This alias is already used by an active email template.']);
        }

        $template->update(['status' => 'active']);

        return redirect()->route('app.email-templates.edit', $template)->with('status', 'Email template restored.');
    }

    private function findTemplate(int $id): EmailTemplate
    {
        return EmailTemplate::query()->forCurrentDealer()->where('status', '!=', 'deleted')->findOrFail($id);
    }

    private function formResponse(string $mode, ?EmailTemplate $template, int $dealerId): Response
    {
        $departments = EmailTemplate::query()->where('dealer_id', $dealerId)->pluck('name')
            ->merge(self::DEPARTMENTS)->filter()->unique()->sort()->values();

        return Inertia::render('App/EmailTemplates/Form', [
            'mode' => $mode,
            'email_template' => $template ? $this->data($template) : null,
            'departments' => $departments,
            'placeholders' => self::PLACEHOLDERS,
            'action' => $template ? route('app.email-templates.update', $template) : route('app.email-templates.store'),
            'actions' => $template ? [
                'can_update' => Gate::allows('update', $template),
                'archive_url' => Gate::allows('archive', $template) ? route('app.email-templates.archive', $template) : null,
                'restore_url' => Gate::allows('restore', $template) ? route('app.email-templates.restore', $template) : null,
            ] : ['can_update' => true],
        ]);
    }

    private function data(EmailTemplate $template): array
    {
        return [
            'id' => (int) $template->getKey(),
            'name' => $template->name,
            'subject' => $template->subject,
            'channel' => $template->channel ?? 'email',
            'content' => $template->content,
            'reply_address' => $template->reply_address,
            'alias' => $template->alias,
            'status' => $template->status === 'active' ? 'active' : 'inactive',
            'url' => route('app.email-templates.edit', $template),
        ];
    }
}
