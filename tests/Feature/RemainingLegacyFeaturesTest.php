<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\CustomCategory;
use App\Models\CustomField;
use App\Models\Dealer;
use App\Models\FinancialDocument;
use App\Models\Part;
use App\Models\PartExtra;
use App\Models\PartInventoryMovement;
use App\Models\PartSale;
use App\Models\User;
use App\Models\VehicleType;
use App\Models\VehicleTypeLog;
use App\Parts\Sales\PartSaleDocumentType;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Concerns\CreatesTenantTestSchema;
use Tests\TestCase;

final class RemainingLegacyFeaturesTest extends TestCase
{
    use CreatesTenantTestSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createTenantTestSchema();
    }

    private function actor(Dealer $dealer, string $role = 'administrator'): User
    {
        return User::factory()->forDealer($dealer)->create(['type' => $role, 'permissions' => $role]);
    }

    private function quote(Dealer $dealer, string $stock = '5.000'): array
    {
        $part = Part::query()->create(['dealer_id' => $dealer->id, 'code' => 'TEST', 'name' => 'Quoted part', 'stock' => $stock, 'status' => 'active']);
        PartExtra::query()->create(['id' => $part->id, 'cost_price' => '10.00', 'price' => '999.00']);
        $sale = PartSale::query()->create(['dealer_id' => $dealer->id, 'document_type' => 'quote', 'status' => 'posted', 'added_by' => 'Legacy user',
            'customer_name_snapshot' => 'Counter customer', 'document_date' => '2026-07-01', 'net_total' => 100, 'vat_total' => 23, 'gross_total' => 123]);
        $line = $sale->lines()->create(['part_id' => $part->id, 'quantity' => '2.000', 'description_snapshot' => 'Agreed description', 'part_code_snapshot' => 'TEST',
            'unit_price_net' => '50.00', 'unit_price_after_discount_net' => '50.00', 'discount_rate' => 0, 'discount_amount' => 0, 'vat_rate' => 23, 'net_amount' => 100, 'vat_amount' => 23, 'gross_amount' => 123]);

        return [$sale, $part, $line];
    }

    public function test_parts_quote_approval_preserves_the_record_prices_date_and_lines_and_deducts_stock_once(): void
    {
        $dealer = Dealer::factory()->create(['active_period_start' => '2026-07-02']);
        [$quote, $part, $line] = $this->quote($dealer);
        $this->actingAs($this->actor($dealer));
        $this->get(route('app.part-sales.show', $quote))->assertOk()->assertInertia(fn (Assert $page) => $page->where('actions.approve_url', route('app.part-sales.approve', $quote)));
        $this->post(route('app.part-sales.approve', $quote), ['confirmed' => true])->assertSessionHasErrors('quote');
        $this->assertSame(PartSaleDocumentType::Quote, $quote->refresh()->document_type);
        $this->assertSame('5.000', $part->refresh()->stock);
        $this->assertDatabaseCount('financial_documents', 0);
        $this->assertDatabaseCount('part_inventory_movements', 0);

        $dealer->update(['active_period_start' => '2026-07-01']);
        foreach (range(1, 2) as $attempt) {
            $this->post(route('app.part-sales.approve', $quote), ['confirmed' => true])->assertSessionHasNoErrors()->assertRedirect(route('app.part-sales.show', $quote));
        }
        $this->assertSame('3.000', $part->refresh()->stock);
        $this->assertSame(PartSaleDocumentType::Invoice, $quote->refresh()->document_type);
        $this->assertSame('2026-07-01', $quote->document_date->toDateString());
        $this->assertSame('123.00', $quote->gross_total);
        $this->assertSame('50.00', $line->refresh()->unit_price_net);
        $this->assertSame($line->id, $quote->lines()->sole()->id);
        $this->assertSame(1, FinancialDocument::query()->count());
        $this->assertSame(1, PartInventoryMovement::query()->count());
    }

    public function test_quote_approval_rejects_insufficient_stock_foreign_dealers_and_unapproved_users(): void
    {
        $dealer = Dealer::factory()->create();
        [$quote, $part] = $this->quote($dealer, '1.000');
        $this->actingAs($this->actor($dealer))->post(route('app.part-sales.approve', $quote), ['confirmed' => true])->assertSessionHasErrors('quote');
        $this->assertSame('1.000', $part->refresh()->stock);
        $this->assertSame(PartSaleDocumentType::Quote, $quote->refresh()->document_type);
        $this->assertSame(0, FinancialDocument::query()->count());
        $this->actingAs($this->actor(Dealer::factory()->create()))->post(route('app.part-sales.approve', $quote), ['confirmed' => true])->assertNotFound();
        $this->actingAs($this->actor($dealer, 'technician'))->post(route('app.part-sales.approve', $quote), ['confirmed' => true])->assertForbidden();
    }

    public function test_custom_field_groups_rename_associated_fields_preserve_values_and_limit_inactive_groups(): void
    {
        $dealer = Dealer::factory()->create();
        $group = CustomCategory::query()->create(['dealer_id' => $dealer->id, 'category' => 'Old group', 'status' => 'active']);
        $field = CustomField::query()->create(['dealer_id' => $dealer->id, 'category' => 'Old group', 'name' => 'Known field', 'section' => 'contacts', 'type' => 'text', 'required' => 'no', 'status' => 'active']);
        $contact = Contact::factory()->forDealer($dealer)->create(['custom' => ['Known field' => 'Preserved']]);
        $this->actingAs($this->actor($dealer))->put(route('app.custom-field-groups.update', $group), ['name' => 'New group', 'status' => 'inactive'])->assertSessionHasNoErrors();
        $this->assertSame('New group', $field->refresh()->category);
        $this->assertSame(['Known field' => 'Preserved'], $contact->refresh()->custom);
        $this->post(route('app.custom-fields.store'), ['name' => 'New field', 'category' => 'New group', 'section' => 'contacts', 'type' => 'text', 'required' => false, 'options' => []])->assertSessionHasErrors('category');
        $this->put(route('app.custom-field-groups.update', $group), ['name' => 'New group', 'status' => 'active'])->assertSessionHasNoErrors();
        $this->post(route('app.custom-field-groups.store'), ['name' => 'new GROUP', 'status' => 'active'])->assertSessionHasErrors('name');
        $this->actingAs($this->actor(Dealer::factory()->create()))->put(route('app.custom-field-groups.update', $group), ['name' => 'Foreign', 'status' => 'active'])->assertNotFound();
    }

    public function test_vehicle_category_history_reads_native_and_legacy_changes_with_author_names_and_dealer_scope(): void
    {
        $dealer = Dealer::factory()->create();
        $actor = $this->actor($dealer);
        $category = VehicleType::query()->create(['dealer_id' => $dealer->id, 'name' => 'Used vehicles', 'type' => 'used vehicle', 'status' => 'active']);
        VehicleTypeLog::query()->create(['vehicle_type_id' => $category->id, 'user_id' => $actor->id, 'action' => 'edit', 'date' => now(), 'data' => ['before' => ['name' => 'Old name'], 'after' => ['name' => 'Used vehicles']]]);
        VehicleTypeLog::query()->create(['vehicle_type_id' => $category->id, 'user_id' => $actor->id, 'action' => 'edit', 'date' => now()->subDay(), 'data' => ['changes' => ['typeIncludeRetailAverageCalc' => ['old' => '0', 'new' => '1']]]]);
        $this->actingAs($actor)->get(route('app.vehicle-categories.history', $category))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('logs.data.0.user', $actor->name)->where('logs.data.0.changes.name.old', 'Old name')->where('logs.data.1.changes.typeIncludeRetailAverageCalc.new', '1'));
        $this->actingAs($this->actor(Dealer::factory()->create()))->get(route('app.vehicle-categories.history', $category))->assertNotFound();
    }

    public function test_dashboard_settings_preserve_other_keys_and_reject_foreign_or_nonretail_categories(): void
    {
        $dealer = Dealer::factory()->create(['dashboard_settings' => ['futureOption' => 'Keep']]);
        $category = VehicleType::query()->create(['dealer_id' => $dealer->id, 'name' => 'Retail', 'status' => 'active', 'type' => 'used vehicle', 'include_retail_average_calc' => true]);
        $other = VehicleType::query()->create(['dealer_id' => $dealer->id, 'name' => 'Other', 'status' => 'active', 'type' => 'trade vehicle', 'include_retail_average_calc' => false]);
        $this->actingAs($this->actor($dealer))->get(route('app.dashboard.settings'))->assertOk()->assertInertia(fn (Assert $page) => $page->where('settings.retailCategories', [$category->id]));
        $data = ['retailCategories' => [$category->id], 'retailCostIds' => [], 'retailFinanceSubsidy' => false, 'reconditioningCategories' => [$category->id]];
        $this->put(route('app.dashboard.settings.update'), $data)->assertSessionHasNoErrors();
        $this->assertSame('Keep', $dealer->refresh()->dashboard_settings['futureOption']);
        $this->assertFalse($dealer->dashboard_settings['retailFinanceSubsidy']);
        $this->put(route('app.dashboard.settings.update'), [...$data, 'reconditioningCategories' => [$other->id]])->assertSessionHasErrors('reconditioningCategories');
        $foreign = VehicleType::query()->create(['dealer_id' => Dealer::factory()->create()->id, 'name' => 'Foreign', 'status' => 'active', 'type' => 'used vehicle']);
        $this->put(route('app.dashboard.settings.update'), [...$data, 'retailCategories' => [$foreign->id]])->assertSessionHasErrors('retailCategories.0');
    }
}
