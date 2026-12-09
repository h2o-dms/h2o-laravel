<?php

namespace App\Http\Middleware;

use App\Branding\NavigationIcons;
use App\Integrations\DealerIntegrationSettings;
use App\Models\Automation;
use App\Models\Category;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Cost;
use App\Models\CustomField;
use App\Models\EmailTemplate;
use App\Models\FinancialDocument;
use App\Models\Integration;
use App\Models\JobCard;
use App\Models\JobCardPipeline;
use App\Models\Keyboard;
use App\Models\Lead;
use App\Models\OverheadTransaction;
use App\Models\Part;
use App\Models\PartPurchase;
use App\Models\PartSale;
use App\Models\PaymentPartner;
use App\Models\Quote;
use App\Models\Reminder;
use App\Models\Report;
use App\Models\Sale;
use App\Models\SavedView;
use App\Models\ScheduleEntry;
use App\Models\Target;
use App\Models\User;
use App\Models\VatType;
use App\Models\Vehicle;
use App\Models\VehicleType;
use App\Support\AppLandingPage;
use App\Users\DealerUserRole;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $area = $request->routeIs('admin.*') ? 'admin' : 'app';
        $guard = $area === 'admin' ? 'admin' : 'web';
        $user = $request->routeIs('app.profile.password.change') ? null : Auth::guard($guard)->user();
        $dealer = $area === 'app' && $user
            ? $user->dealer
            : null;
        $communicationSummary = $area === 'app' && $user
            ? $this->communicationSummary($user)
            : ['notifications' => ['unread_count' => 0, 'latest' => []], 'chat_unread_count' => 0];

        return [
            ...parent::share($request),
            'branding' => ['system_icon_url' => fn () => app(NavigationIcons::class)->url()],
            'auth' => [
                'area' => $area,
                'user' => $user ? [
                    'id' => $user->getKey(),
                    'name' => $area === 'admin'
                        ? ($user->admin_name ?: $user->name)
                        : $user->name,
                    'email' => $user->email,
                    'dealer_id' => $user->dealer_id,
                    'operational_role' => $user->operationalRole(),
                    'access_level' => $user->accessLevel(),
                    'can_access_admin' => $user->canAccessAdmin(),
                    'admin_permissions' => $area === 'admin'
                        ? ($user->admin_permissions ?? [])
                        : [],
                ] : null,
                'can' => [
                    'admin_manage_branding' => $area === 'admin' && $user && $user->hasAdminPermission('branding.manage'),
                    'admin_view_dealers' => $area === 'admin'
                        && $user
                        && $user->hasAdminPermission('dealers.view'),
                    'admin_manage_plans' => $area === 'admin'
                        && $user
                        && $user->hasAdminPermission('plans.manage'),
                    'admin_manage_catalogue' => $area === 'admin' && $user && $user->hasAdminPermission('catalogue.manage'),
                    'admin_manage_dealer_imports' => $area === 'admin' && $user && $user->hasAdminPermission('dealer-imports.manage'),
                    'admin_manage_dealers' => $area === 'admin' && $user && $user->hasAdminPermission('dealers.manage'),
                    'admin_manage_mail' => $area === 'admin'
                        && $user
                        && $user->hasAdminPermission('mail.manage'),
                    'view_contacts' => $area === 'app'
                        && $user
                        && $user->can('viewAny', Contact::class),
                    'create_contacts' => $area === 'app'
                        && $user
                        && $user->can('create', Contact::class),
                    'view_costs' => $area === 'app'
                        && $user
                        && $user->can('viewAny', Cost::class),
                    'manage_costs' => $area === 'app'
                        && $user
                        && $user->can('create', Cost::class),
                    'view_leads' => $area === 'app'
                        && $user
                        && $user->can('viewAny', Lead::class),
                    'create_leads' => $area === 'app'
                        && $user
                        && $user->can('create', Lead::class),
                    'view_parts' => $area === 'app'
                        && $user
                        && $user->can('viewAny', Part::class),
                    'manage_parts' => $area === 'app'
                        && $user
                        && $user->can('create', Part::class),
                    'view_part_purchases' => $area === 'app'
                        && $user
                        && $user->can('viewAny', PartPurchase::class),
                    'create_part_purchases' => $area === 'app'
                        && $user
                        && $user->can('create', PartPurchase::class),
                    'view_part_sales' => $area === 'app'
                        && $user
                        && $user->can('viewAny', PartSale::class),
                    'create_part_sales' => $area === 'app'
                        && $user
                        && $user->can('create', PartSale::class),
                    'view_financial_documents' => $area === 'app'
                        && $user
                        && $user->can('viewAny', FinancialDocument::class),
                    'view_overheads' => $area === 'app'
                        && $user
                        && $user->can('viewAny', OverheadTransaction::class),
                    'create_overheads' => $area === 'app'
                        && $user
                        && $user->can('create', OverheadTransaction::class),
                    'view_quotes' => $area === 'app'
                        && $user
                        && $user->can('viewAny', Quote::class),
                    'create_quotes' => $area === 'app'
                        && $user
                        && $user->can('create', Quote::class),
                    'view_job_cards' => $area === 'app'
                        && $user
                        && $user->can('viewAny', JobCard::class),
                    'view_technician_job_cards' => $area === 'app'
                        && $user
                        && $user->operationalRole() === DealerUserRole::Technician->value,
                    'view_scheduler' => $area === 'app'
                        && $user
                        && $user->can('viewAny', ScheduleEntry::class),
                    'view_vehicle_sales' => $area === 'app'
                        && $user
                        && $user->can('viewAny', Sale::class),
                    'create_vehicle_sales' => $area === 'app'
                        && $user
                        && $user->can('create', Sale::class),
                    'manage_payment_partners' => $area === 'app'
                        && $user
                        && $user->can('viewAny', PaymentPartner::class),
                    'manage_health_checks' => $area === 'app' && $dealer?->health_check_enabled
                        && $user?->hasOperationalPermission(['service advisor', 'service manager']),
                    'manage_job_card_pipelines' => $area === 'app'
                        && $user
                        && $user->can('viewAny', JobCardPipeline::class),
                    'view_vehicles' => $area === 'app'
                        && $user
                        && $user->can('viewAny', Vehicle::class),
                    'create_vehicles' => $area === 'app'
                        && $user
                        && $user->can('create', Vehicle::class),
                    'manage_uploader' => $area === 'app'
                        && $user
                        && $user->can('viewUploader', Vehicle::class),
                    'manage_views' => $area === 'app'
                        && $user
                        && $user->can('viewAny', SavedView::class),
                    'manage_integrations' => $area === 'app'
                        && $user
                        && $user->can('viewAny', Integration::class),
                    'manage_users' => $area === 'app'
                        && $user
                        && $user->can('viewAny', User::class),
                    'manage_technicians' => $area === 'app'
                        && $user
                        && $user->can('reorderTechnicians', User::class),
                    'manage_vat_rates' => $area === 'app'
                        && $user
                        && $user->can('viewAny', VatType::class),
                    'manage_keyboards' => $area === 'app'
                        && $user
                        && $user->can('viewAny', Keyboard::class),
                    'manage_stock_lists' => $area === 'app'
                        && $user
                        && $user->can('viewAny', Category::class),
                    'manage_vehicle_categories' => $area === 'app'
                        && $user
                        && $user->can('viewAny', VehicleType::class),
                    'manage_custom_fields' => $area === 'app'
                        && $user
                        && $user->can('viewAny', CustomField::class),
                    'manage_email_templates' => $area === 'app'
                        && $user
                        && $user->can('viewAny', EmailTemplate::class),
                    'manage_dealer_info' => $area === 'app'
                        && $user
                        && $dealer
                        && $user->can('view', $dealer),
                    'manage_targets' => $area === 'app'
                        && $user
                        && $user->can('viewAny', Target::class),
                    'view_reports' => $area === 'app'
                        && $user
                        && $user->can('viewAny', Report::class),
                    'view_profit_loss' => $area === 'app'
                        && $user
                        && $user->can('viewProfitAndLoss', Report::class),
                    'view_performance_dashboard' => $area === 'app'
                        && $user
                        && $user->can('viewProfitAndLoss', Report::class),
                    'manage_automations' => $area === 'app'
                        && $user
                        && $user->can('viewAny', Automation::class),
                    'view_reminders' => $area === 'app' && $user && $user->can('viewAny', Reminder::class),
                    'use_chat' => $area === 'app' && $user && $user->can('viewAny', Conversation::class),
                ],
                'home_url' => $area === 'admin'
                    ? route('admin.dashboard')
                    : ($user ? AppLandingPage::url($user) : route('app.dashboard')),
                'logout_url' => $area === 'admin'
                    ? route('admin.logout')
                    : route('logout'),
            ],
            'dealer' => $dealer ? [
                'id' => $dealer->getKey(),
                'name' => $dealer->name,
                'currency' => $dealer->currency,
                'onboarding_pending' => (bool) $dealer->onboarding_pending,
                'icon_url' => fn () => app(NavigationIcons::class)->url($dealer),
            ] : null,
            'communications' => $communicationSummary,
            'impersonation' => $area === 'app' && $request->session()->has('impersonator_admin_id') ? [
                'active' => true,
                'stop_url' => route('app.impersonation.stop'),
            ] : null,
            'locale' => [
                'timezone' => config('h2o.display_timezone'),
            ],
            'flash' => [
                'status' => fn (): mixed => $request->session()->get('status'),
                'error' => fn (): mixed => $request->session()->get('error'),
                'temporary_password' => fn (): mixed => $request->session()->get('temporary_password'),
                'temporary_password_for' => fn (): mixed => $request->session()->get('temporary_password_for'),
                'xero_export' => fn (): mixed => $request->session()->get('xero_export'),
                'xero_review_url' => fn (): mixed => $request->session()->get('xero_review_url'),
            ],
            'xero_connected' => fn (): bool => $dealer && app(DealerIntegrationSettings::class)->xeroConnection($dealer->id) !== null,
        ];
    }

    private function communicationSummary(User $user): array
    {
        $notifications = $user->userNotifications()->latest()->limit(10)->get()
            ->map(fn ($notification): array => [
                'id' => $notification->getKey(),
                'type' => $notification->type,
                'title' => $notification->title,
                'body' => $notification->body,
                'link' => $notification->link,
                'data' => $notification->data ?? [],
                'read_at' => $notification->read_at?->toIso8601String(),
                'created_at' => $notification->created_at?->toIso8601String(),
            ]);

        $chatUnread = Conversation::query()
            ->where('dealer_id', $user->dealer_id)
            ->where('status', 'active')
            ->whereHas('participants', fn ($query) => $query->whereKey($user->getKey()))
            ->get(['id'])
            ->sum(function (Conversation $conversation) use ($user): int {
                $lastRead = $conversation->memberships()->where('user_id', $user->getKey())->value('last_read_at');

                return $conversation->messages()
                    ->where(fn ($query) => $query
                        ->whereNull('author_id')
                        ->orWhere('author_id', '!=', $user->getKey()))
                    ->when($lastRead, fn ($query) => $query->where('created_at', '>', $lastRead))
                    ->count();
            });

        return [
            'notifications' => [
                'unread_count' => $user->userNotifications()->whereNull('read_at')->count(),
                'latest' => $notifications,
            ],
            'chat_unread_count' => $chatUnread,
        ];
    }
}
