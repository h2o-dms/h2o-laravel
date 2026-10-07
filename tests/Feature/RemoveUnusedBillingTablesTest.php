<?php

namespace Tests\Feature;

use App\Models\Dealer;
use App\Models\Plan;
use App\Models\Subscription;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Concerns\CreatesTenantTestSchema;
use Tests\TestCase;

class RemoveUnusedBillingTablesTest extends TestCase
{
    use CreatesTenantTestSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createTenantTestSchema();
        (require database_path('migrations/2026_10_06_500000_add_signature_and_billing_integrations.php'))->up();
    }

    private function createRetiredTables(): void
    {
        foreach (['billing_webhook_events', 'billing_operations', 'billing_plan_prices', 'billing_price_history'] as $name) {
            Schema::create($name, function (Blueprint $table) {
                $table->id();
            });
        }
        Schema::create('billing_accounts', function (Blueprint $table) {
            $table->id();
            $table->timestamp('customer_requested_at')->nullable();
            $table->string('stripe_subscription_id')->nullable();
            $table->integer('last_event_created')->default(0);
        });
    }

    private function removal(): Migration
    {
        return require database_path('migrations/2026_10_07_010000_remove_unused_stripe_billing_tables.php');
    }

    public function test_removal_drops_only_the_unused_tables_and_keeps_docusign_and_baseline_data(): void
    {
        $this->createRetiredTables();
        DB::table('billing_accounts')->insert(['last_event_created' => 0]);
        Schema::create('billing_custom_legacy', function (Blueprint $table) {
            $table->id();
        });
        Schema::table('dealers', function (Blueprint $table) {
            $table->string('stripe_id')->nullable();
        });
        $dealer = Dealer::factory()->create(['stripe_id' => 'cus_preserved']);
        $plan = Plan::create(['product' => 'Existing plan', 'amount' => 100, 'currency' => 'eur', 'status' => 'active']);
        $subscription = Subscription::create(['dealer_id' => $dealer->id, 'plan_id' => $plan->id, 'status' => 'active']);
        $dealer->update(['subscription_id' => $subscription->id]);
        $this->removal()->up();
        foreach (['billing_webhook_events', 'billing_operations', 'billing_accounts', 'billing_price_history', 'billing_plan_prices'] as $name) {
            self::assertFalse(Schema::hasTable($name));
        }
        foreach (['docusign_connections', 'signature_envelopes', 'plans', 'subscriptions', 'dealers', 'billing_custom_legacy'] as $name) {
            self::assertTrue(Schema::hasTable($name));
        }
        self::assertSame('cus_preserved', $dealer->refresh()->stripe_id);
        self::assertSame($subscription->id, $dealer->subscription_id);
        self::assertSame('active', $subscription->refresh()->status);
        self::assertSame(1, Plan::count());
    }

    public function test_activity_prevents_any_table_removal(): void
    {
        $this->createRetiredTables();
        DB::table('billing_operations')->insert(['id' => 1]);
        try {
            $this->removal()->up();
            self::fail('Billing operations must be reconciled first.');
        } catch (\RuntimeException $exception) {
            self::assertStringContainsString('Billing activity exists', $exception->getMessage());
        }
        foreach (['billing_webhook_events', 'billing_operations', 'billing_accounts', 'billing_price_history', 'billing_plan_prices', 'docusign_connections', 'signature_envelopes'] as $name) {
            self::assertTrue(Schema::hasTable($name));
        }
    }

    public function test_remote_activity_prevents_removal_of_empty_event_and_operation_tables(): void
    {
        $this->createRetiredTables();
        DB::table('billing_accounts')->insert(['stripe_subscription_id' => 'sub_preserved']);
        $this->expectException(\RuntimeException::class);
        try {
            $this->removal()->up();
        } finally {
            self::assertTrue(Schema::hasTable('billing_accounts'));
            self::assertTrue(Schema::hasTable('billing_operations'));
        }
    }

    public function test_fresh_install_creates_only_signature_tables_and_cleanup_is_a_noop(): void
    {
        $this->removal()->up();
        $this->removal()->down();
        self::assertTrue(Schema::hasTable('docusign_connections'));
        self::assertTrue(Schema::hasTable('signature_envelopes'));
        foreach (['billing_webhook_events', 'billing_operations', 'billing_accounts', 'billing_price_history', 'billing_plan_prices'] as $name) {
            self::assertFalse(Schema::hasTable($name));
        }
    }
}
