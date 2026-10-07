<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Do not discard billing activity if this migration is run in another environment.
        foreach (['billing_webhook_events', 'billing_operations'] as $table) {
            if (Schema::hasTable($table) && DB::table($table)->exists()) {
                throw new RuntimeException('Billing activity exists. Reconcile it before removing unused billing tables.');
            }
        }
        if (Schema::hasTable('billing_accounts') && DB::table('billing_accounts')->whereNotNull('customer_requested_at')->orWhereNotNull('stripe_subscription_id')->orWhere('last_event_created', '>', 0)->exists()) {
            throw new RuntimeException('Remote billing activity exists. Reconcile it before removing unused billing tables.');
        }
        foreach (['billing_webhook_events', 'billing_operations', 'billing_accounts', 'billing_price_history', 'billing_plan_prices'] as $table) {
            Schema::dropIfExists($table);
        }
    }

    public function down(): void
    {
        // The unused integration is retired. Baseline subscriptions and dealer data are untouched.
    }
};
