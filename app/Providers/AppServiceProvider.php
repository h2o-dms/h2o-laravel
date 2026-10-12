<?php

namespace App\Providers;

use App\Admin\RecordDealerCreator;
use App\Auth\LegacyUserProvider;
use App\Leads\InboundEmail\LeadMailboxClient;
use App\Leads\InboundEmail\WebklexLeadMailboxClient;
use App\Mail\CentralMailSettings;
use App\Models\AppliedCost;
use App\Models\Automation;
use App\Models\Category;
use App\Models\Contact;
use App\Models\ContactDeposit;
use App\Models\Conversation;
use App\Models\Cost;
use App\Models\CustomField;
use App\Models\Dealer;
use App\Models\EmailTemplate;
use App\Models\FinancialDocument;
use App\Models\Integration;
use App\Models\JobCard;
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
use App\Policies\AppliedCostPolicy;
use App\Policies\AutomationPolicy;
use App\Policies\CategoryPolicy;
use App\Policies\ContactDepositPolicy;
use App\Policies\ContactPolicy;
use App\Policies\ConversationPolicy;
use App\Policies\CostPolicy;
use App\Policies\CustomFieldPolicy;
use App\Policies\DealerPolicy;
use App\Policies\EmailTemplatePolicy;
use App\Policies\FinancialDocumentPolicy;
use App\Policies\IntegrationPolicy;
use App\Policies\KeyboardPolicy;
use App\Policies\LeadPolicy;
use App\Policies\OverheadTransactionPolicy;
use App\Policies\PartPolicy;
use App\Policies\PartPurchasePolicy;
use App\Policies\PartSalePolicy;
use App\Policies\PaymentPartnerPolicy;
use App\Policies\QuotePolicy;
use App\Policies\ReminderPolicy;
use App\Policies\ReportPolicy;
use App\Policies\SalePolicy;
use App\Policies\SavedViewPolicy;
use App\Policies\ScheduleEntryPolicy;
use App\Policies\TargetPolicy;
use App\Policies\UserPolicy;
use App\Policies\VatTypePolicy;
use App\Policies\VehicleTypePolicy;
use App\Tenancy\DealerContext;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(DealerContext::class);
        $this->app->bind(LeadMailboxClient::class, WebklexLeadMailboxClient::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        foreach (array_keys(RecordDealerCreator::MODULES) as $model) {
            $model::observe(RecordDealerCreator::class);
        }

        $this->app->booted(fn () => $this->app->make(CentralMailSettings::class)->apply());

        Relation::enforceMorphMap([
            'vehicle' => Vehicle::class,
            'sale' => Sale::class,
            'jobcard' => JobCard::class,
            'contact' => Contact::class,
            'lead' => Lead::class,
            'quote' => Quote::class,
        ]);

        Gate::policy(Contact::class, ContactPolicy::class);
        Gate::policy(ContactDeposit::class, ContactDepositPolicy::class);
        Gate::policy(Automation::class, AutomationPolicy::class);
        Gate::policy(Conversation::class, ConversationPolicy::class);
        Gate::policy(Cost::class, CostPolicy::class);
        Gate::policy(Category::class, CategoryPolicy::class);
        Gate::policy(CustomField::class, CustomFieldPolicy::class);
        Gate::policy(Dealer::class, DealerPolicy::class);
        Gate::policy(EmailTemplate::class, EmailTemplatePolicy::class);
        Gate::policy(FinancialDocument::class, FinancialDocumentPolicy::class);
        Gate::policy(AppliedCost::class, AppliedCostPolicy::class);
        Gate::policy(Integration::class, IntegrationPolicy::class);
        Gate::policy(Keyboard::class, KeyboardPolicy::class);
        Gate::policy(Lead::class, LeadPolicy::class);
        Gate::policy(Part::class, PartPolicy::class);
        Gate::policy(PartPurchase::class, PartPurchasePolicy::class);
        Gate::policy(PartSale::class, PartSalePolicy::class);
        Gate::policy(OverheadTransaction::class, OverheadTransactionPolicy::class);
        Gate::policy(PaymentPartner::class, PaymentPartnerPolicy::class);
        Gate::policy(Quote::class, QuotePolicy::class);
        Gate::policy(Reminder::class, ReminderPolicy::class);
        Gate::policy(Report::class, ReportPolicy::class);
        Gate::policy(Sale::class, SalePolicy::class);
        Gate::policy(ScheduleEntry::class, ScheduleEntryPolicy::class);
        Gate::policy(SavedView::class, SavedViewPolicy::class);
        Gate::policy(Target::class, TargetPolicy::class);
        Gate::policy(User::class, UserPolicy::class);
        Gate::policy(VatType::class, VatTypePolicy::class);
        Gate::policy(VehicleType::class, VehicleTypePolicy::class);

        Auth::provider('legacy-users', function ($app, array $config): LegacyUserProvider {
            return new LegacyUserProvider($app['hash'], $config['model']);
        });

        Gate::define('access-app', fn (User $user): bool => $user->canAccessApp());
        Gate::define('access-admin', fn (User $user): bool => $user->canAccessAdmin());
        Gate::define('dealer.permission', fn (User $user, array|string $permissions = []): bool => $user->hasOperationalPermission($permissions));
        Gate::define('admin.permission', fn (User $user, array|string $permissions = []): bool => $user->hasAdminPermission($permissions));
    }
}
