<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Contact;
use App\Models\CustomField;
use App\Models\Dealer;
use App\Models\Part;
use App\Models\PartExtra;
use App\Models\PartSale;
use App\Models\Report;
use App\Models\Sale;
use App\Models\SaleFinancial;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleExtra;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Concerns\CreatesTenantTestSchema;
use Tests\TestCase;

final class ListingSortingTest extends TestCase
{
    use CreatesTenantTestSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createTenantTestSchema();
    }

    private function actor(Dealer $dealer): User
    {
        return User::factory()->forDealer($dealer)->create(['type' => 'super admin', 'permissions' => 'super admin']);
    }

    private function vehicle(Dealer $dealer, array $attributes = []): Vehicle
    {
        return Vehicle::query()->create([...[
            'dealer_id' => $dealer->id, 'registration' => (string) Str::uuid(),
            'make_name' => 'Sorting', 'model_name' => 'Car', 'trim' => '', 'model_id' => 0,
            'status' => 'stock', 'date_bought' => '2026-01-01', 'purchase_price' => 100, 'sticker_price' => 200,
        ], ...$attributes]);
    }

    public function test_contact_sorting_covers_every_filtered_page_and_preserves_dealer_scope_and_query_parameters(): void
    {
        $dealer = Dealer::factory()->create();
        $ids = [];
        foreach (range(31, 1) as $number) {
            $ids[$number] = Contact::factory()->forDealer($dealer)->create(['name' => null, 'first_name' => 'Sorting Contact', 'last_name' => sprintf('%02d', $number), 'type' => 'customer'])->id;
        }
        Contact::factory()->forDealer(Dealer::factory()->create())->create(['first_name' => 'Sorting Contact', 'last_name' => '00']);
        Contact::factory()->forDealer($dealer)->create(['first_name' => 'Sorting Contact', 'last_name' => '00', 'type' => 'supplier']);
        $filters = ['search' => 'Sorting Contact', 'type' => 'customer', 'sort' => 'contact:asc', 'per_page' => 25];
        $this->actingAs($this->actor($dealer))->get(route('app.contacts.index', $filters))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('contacts.total', 31)->where('contacts.data.0.id', $ids[1])
                ->where('contacts.data.24.id', $ids[25])->where('filters.sort', 'contact:asc')
                ->where('contacts.next_page_url', fn ($url) => str_contains(urldecode($url), 'sort=contact:asc') && str_contains($url, 'page=2') && str_contains($url, 'type=customer')));
        $this->get(route('app.contacts.index', [...$filters, 'page' => 2]))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('contacts.data.0.id', $ids[26])->where('contacts.data.5.id', $ids[31]));
        $this->get(route('app.contacts.index', [...$filters, 'sort' => 'contact:desc']))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('contacts.data.0.id', $ids[31])->where('contacts.data.24.id', $ids[7]));
    }

    public function test_part_price_columns_sort_as_numbers_in_both_directions(): void
    {
        $dealer = Dealer::factory()->create();
        $ids = [];
        foreach ([100, 2, 10] as $amount) {
            $part = Part::query()->create(['dealer_id' => $dealer->id, 'code' => 'SORT-'.$amount, 'name' => 'Sorting part', 'status' => 'active', 'stock' => $amount]);
            PartExtra::query()->create(['id' => $part->id, 'cost_price' => (string) $amount, 'price' => (string) $amount]);
            $ids[$amount] = $part->id;
        }
        $this->actingAs($this->actor($dealer))->get(route('app.parts.index', ['sort' => 'cost_price:asc']))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('parts.data.0.id', $ids[2])->where('parts.data.1.id', $ids[10])->where('parts.data.2.id', $ids[100]));
        $this->get(route('app.parts.index', ['sort' => 'cost_price:desc']))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('parts.data.0.id', $ids[100])->where('parts.data.2.id', $ids[2]));
    }

    public function test_vehicle_category_sorts_by_the_displayed_name_instead_of_its_id(): void
    {
        $dealer = Dealer::factory()->create();
        $z = Category::query()->create(['dealer_id' => $dealer->id, 'name' => 'Zulu']);
        $a = Category::query()->create(['dealer_id' => $dealer->id, 'name' => 'Alpha']);
        $zCar = $this->vehicle($dealer, ['category_id' => $z->id]);
        $aCar = $this->vehicle($dealer, ['category_id' => $a->id]);
        $this->actingAs($this->actor($dealer))->get(route('app.vehicles.index', ['sort' => 'category:asc']))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('vehicles.data.0.id', $aCar->id)->where('vehicles.data.1.id', $zCar->id));
        $this->get(route('app.vehicles.index', ['sort' => 'category:desc']))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('vehicles.data.0.id', $zCar->id));
    }

    public function test_custom_numeric_fields_sort_by_their_values_and_foreign_fields_are_rejected(): void
    {
        $dealer = Dealer::factory()->create();
        $field = CustomField::query()->create(['dealer_id' => $dealer->id, 'name' => 'Sorting score', 'section' => 'current stock', 'type' => 'number', 'status' => 'active']);
        $ids = [];
        foreach ([10, 2] as $value) {
            $vehicle = $this->vehicle($dealer);
            VehicleExtra::query()->create(['id' => $vehicle->id, 'custom' => ['Sorting score' => (string) $value]]);
            $ids[$value] = $vehicle->id;
        }
        $this->actingAs($this->actor($dealer))->get(route('app.vehicles.index', ['sort' => 'custom_field_'.$field->id.':asc']))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('vehicles.data.0.id', $ids[2])->where('vehicles.data.1.id', $ids[10]));
        $foreign = CustomField::query()->create(['dealer_id' => Dealer::factory()->create()->id, 'name' => 'Other score', 'section' => 'current stock', 'type' => 'number', 'status' => 'active']);
        $this->get(route('app.vehicles.index', ['sort' => 'custom_field_'.$foreign->id.':asc']))->assertSessionHasErrors('sort');
        $this->get(route('app.vehicles.index', ['sort' => 'registration:asc; DROP TABLE vehicles']))->assertSessionHasErrors('sort');
        $this->get(route('app.vehicles.index', ['sort' => 'not_a_column:asc']))->assertSessionHasErrors('sort');
    }

    public function test_sold_stock_invoice_sorting_uses_the_financial_snapshot(): void
    {
        $dealer = Dealer::factory()->create();
        $ids = [];
        foreach ([[500, 9999], [1000, 1]] as [$gross, $legacy]) {
            $vehicle = $this->vehicle($dealer, ['status' => 'sold']);
            $sale = Sale::query()->create(['dealer_id' => $dealer->id, 'vehicle_id' => $vehicle->id, 'status' => 'sold', 'date' => now(), 'retail_price' => $legacy]);
            SaleFinancial::query()->create(['sale_id' => $sale->id, 'dealer_id' => $dealer->id, 'invoice_gross' => (string) $gross]);
            $ids[$gross] = $sale->id;
        }
        $this->actingAs($this->actor($dealer))->get(route('app.sold-stock.index', ['sort' => 'invoice_price:asc']))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('sales.data.0.id', $ids[500])->where('sales.data.1.id', $ids[1000]));
        $this->get(route('app.sold-stock.index', ['sort' => 'invoice_price:desc']))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('sales.data.0.id', $ids[1000]));
    }

    public function test_invoice_source_amount_sorting_uses_signed_credit_note_amounts(): void
    {
        $dealer = Dealer::factory()->create();
        $invoice = PartSale::query()->create(['dealer_id' => $dealer->id, 'document_type' => 'invoice', 'status' => 'posted', 'customer_name_snapshot' => 'Sorting customer', 'gross_total' => 2, 'document_date' => '2026-10-14', 'added_by' => 'Sorting user']);
        $credit = PartSale::query()->create(['dealer_id' => $dealer->id, 'document_type' => 'credit_note', 'status' => 'posted', 'customer_name_snapshot' => 'Sorting customer', 'gross_total' => 100, 'document_date' => '2026-10-14', 'added_by' => 'Sorting user']);
        $this->actingAs($this->actor($dealer))->get(route('app.financial-documents.index', ['category' => 'part_sales', 'sort' => 'amount:asc']))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('source_rows.data.0.id', $credit->id)->where('source_rows.data.0.amount', '-100.00')->where('source_rows.data.1.id', $invoice->id));
        $this->get(route('app.financial-documents.index', ['category' => 'part_sales', 'sort' => 'amount:desc']))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('source_rows.data.0.id', $invoice->id));
    }

    public function test_report_list_sorts_before_pagination(): void
    {
        $dealer = Dealer::factory()->create();
        $user = $this->actor($dealer);
        $ids = [];
        foreach (range(30, 1) as $number) {
            $report = Report::query()->create(['dealer_id' => $dealer->id, 'title' => sprintf('Sorting report %02d', $number), 'section' => 'contacts', 'status' => 'active', 'fields' => ['First Name'], 'rules' => [], 'share' => [], 'created_by_user_id' => $user->id, 'created_by' => $user->name, 'created_date' => now()]);
            $ids[$number] = $report->id;
        }
        $this->actingAs($user)->get(route('app.reports.index', ['sort' => 'title:asc']))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('reports.data.0.id', $ids[1])->where('reports.total', 30));
        $this->get(route('app.reports.index', ['sort' => 'title:asc', 'page' => 2]))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('reports.data.0.id', $ids[26]));
        $this->get(route('app.reports.index', ['sort' => 'title:desc']))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('reports.data.0.id', $ids[30]));
    }

    public function test_back_office_dealers_sort_by_names_and_active_user_counts(): void
    {
        $middle = Dealer::factory()->create(['name' => 'Middle Motors']);
        $z = Dealer::factory()->create(['name' => 'Zulu Motors']);
        $a = Dealer::factory()->create(['name' => 'Alpha Motors']);
        User::factory()->forDealer($z)->count(3)->create();
        $admin = $this->actor($middle);
        $admin->update(['can_access_admin' => true, 'admin_status' => 'active']);
        $this->actingAs($admin, 'admin')->get(route('admin.dealers.index', ['sort' => 'dealer:asc']))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('dealers.data.0.id', $a->id)->where('dealers.data.2.id', $z->id));
        $this->get(route('admin.dealers.index', ['sort' => 'users:desc']))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('dealers.data.0.id', $z->id));
    }
}
