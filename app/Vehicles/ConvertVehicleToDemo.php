<?php

namespace App\Vehicles;

use App\Integrations\PrepareVehiclePurchaseBill;
use App\Models\Contact;
use App\Models\Dealer;
use App\Models\PaymentPartner;
use App\Models\Sale;
use App\Models\SaleExtra;
use App\Models\User;
use App\Models\VatType;
use App\Models\Vehicle;
use App\Models\VehicleExtra;
use App\Models\VehicleType;
use App\Sales\Financials\BuildVehicleSaleFinancialInput;
use App\Sales\Financials\DecimalMoney;
use App\Sales\Financials\PersistSaleFinancialCalculation;
use App\Sales\PostVehicleSaleInvoice;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

final class ConvertVehicleToDemo
{
    public function handle(int $vehicleId, array $data, User $actor): Vehicle
    {
        $files = [];
        try {
            return DB::transaction(function () use ($vehicleId, $data, $actor, &$files): Vehicle {
                $dealer = Dealer::query()->lockForUpdate()->findOrFail($actor->dealer_id);
                $source = Vehicle::query()->forDealer($actor->dealer_id)->with(['extra', 'appliedCosts', 'jobCards.workCategory'])->lockForUpdate()->findOrFail($vehicleId);
                Gate::forUser($actor)->authorize('demo', $source);
                if ($source->sales()->whereNotIn('status', ['cancelled', 'credited', 'deleted'])->exists()) {
                    throw ValidationException::withMessages(['vehicle' => 'This vehicle already has an active sale.']);
                }
                $date = Carbon::createFromFormat('!Y-m-d', $data['sale_date'], config('h2o.display_timezone'));
                if ($date->isFuture() || ! $dealer->activePeriodContains($data['sale_date'])) {
                    throw ValidationException::withMessages(['sale_date' => 'Select a date within the active accounting period and no later than today.']);
                }
                $date->setTime(12, 0);
                $type = VehicleType::query()->forDealer($actor->dealer_id)->where('status', 'active')->findOrFail($data['vehicle_type_id']);
                $purchaseVat = VatType::query()->forDealer($actor->dealer_id)->where('status', 'active')->where('type', 'purchases')->where('parts', 0)->findOrFail($data['vat_type_id']);
                $scheme = $source->vatType()->forDealer($dealer->id)->value('scheme') ?? $purchaseVat->scheme;
                $salesVat = VatType::query()->forDealer($actor->dealer_id)->where('status', 'active')->where('type', 'sales')->where('applies_to_vehicles', true)->where('scheme', $scheme)->orderBy('id')->first();
                if (! $salesVat) {
                    throw ValidationException::withMessages(['vat_type_id' => 'Create an active sales VAT rate matching the purchase scheme of the original vehicle.']);
                }
                $gross = DecimalMoney::cents((string) $data['sale_price']);
                if ($gross <= 0) {
                    throw ValidationException::withMessages(['sale_price' => 'Enter a positive sale price.']);
                }
                $contact = Contact::query()->forDealer($actor->dealer_id)->whereIn('status', ['active', 'contact'])->where(function ($query) use ($dealer): void {
                    $query->where('name', $dealer->name);
                    if (filled($dealer->email)) {
                        $query->orWhere('email', $dealer->email);
                    }
                })->orderBy('id')->first();
                $contact ??= new Contact(['dealer_id' => $dealer->id, 'name' => $dealer->name, 'first_name' => $dealer->name, 'last_name' => '', 'email' => (string) $dealer->email, 'phone_number' => (string) $dealer->contact_number, 'address' => $dealer->address, 'status' => 'active', 'created_date' => now('UTC')]);
                $contact->fill(['type' => 'both'])->save();
                $salespeople = User::query()->forDealer($dealer->id)->where('status', 'active')->orderBy('id')->get()
                    ->filter(fn (User $user) => in_array($user->operationalRole(), ['sales manager', 'sales executive', 'salesperson'], true));
                $salesperson = $salespeople->firstWhere('id', $actor->id)
                    ?? $salespeople->first(fn (User $user) => $user->operationalRole() === 'sales manager') ?? $salespeople->first() ?? $actor;
                $cash = PaymentPartner::query()->forDealer($dealer->id)->salesFinance()->whereRaw('LOWER(name) LIKE ?', ['%cash%'])
                    ->orderByRaw("CASE WHEN LOWER(TRIM(name)) = 'cash' THEN 0 ELSE 1 END")->orderBy('id')->first();
                $sale = Sale::query()->create(['dealer_id' => $dealer->id, 'vehicle_id' => $source->id, 'customer_id' => $contact->id, 'customer_name' => $contact->name ?: trim($contact->first_name.' '.$contact->last_name),
                    'vat' => 0, 'costs' => 0, 'net_profit' => 0, 'gross_profit' => 0, 'costs_vat' => 0, 'parts' => 0, 'parts_vat' => 0, 'net_invoice' => 0, 'gross_net_profit' => 0,
                    'status' => 'sold', 'demo' => true, 'date' => $date->copy()->utc(), 'retail_price' => DecimalMoney::decimal($gross), 'discount' => '0.00', 'finance_subsidy' => '0.00',
                    'payment_partner_id' => $cash?->id, 'salesperson_id' => $salesperson->id, 'salesperson_name' => $salesperson->name, 'days' => max(0, (int) ($source->date_bought?->diffInDays($date) ?? 0))]);
                SaleExtra::query()->create(['id' => $sale->id, 'recorded_by' => $actor->name, 'date_recorded' => now('UTC'), 'vat_type_id' => $salesVat->id, 'vat_scheme' => $salesVat->scheme, 'warranty_expiry' => $date->copy()->utc(), 'payment_method' => $cash?->name ?? '', 'trade_in' => 'no', 'odometer' => $source->extra?->odometer ?? 0, 'odometer_type' => $source->extra?->odometer_type ?: 'km']);
                app(PersistSaleFinancialCalculation::class)->handle($sale, app(BuildVehicleSaleFinancialInput::class)->handle($sale, $source, $salesVat));
                app(PostVehicleSaleInvoice::class)->handle($sale, $actor);
                $sale->financial()->update(['invoice_locked_at' => now('UTC')]);
                $source->update(['status' => 'sold']);
                $vat = $purchaseVat->scheme === 'margin' ? 0 : (int) round($gross * DecimalMoney::rateBasisPoints((string) $purchaseVat->rate) / (10000 + DecimalMoney::rateBasisPoints((string) $purchaseVat->rate)));
                $vehicle = $source->replicate();
                $vehicle->fill(['status' => 'stock', 'type_id' => $type->id, 'type' => $type->type, 'stock_number' => ((int) Vehicle::query()->forDealer($dealer->id)->max('stock_number')) + 1,
                    'purchase_price' => DecimalMoney::decimal($gross), 'vat' => DecimalMoney::decimal($vat), 'vat_type_id' => $purchaseVat->id, 'date_bought' => $date->copy()->utc(), 'created_date' => now('UTC'), 'added_by' => $actor->name,
                    'supplier_id' => $contact->id, 'supplier_name' => $sale->customer_name, 'supplier_reference' => 'Demo', 'xero_id' => null, 'total_cost' => DecimalMoney::decimal($gross - $vat), 'total_cost_inc_vat' => DecimalMoney::decimal($gross), 'archive' => false, 'archive_reason' => null, 'archive_by' => null])->save();
                $extra = $source->extra?->replicate() ?? new VehicleExtra(VehiclePhotos::extraDefaults());
                $extra->fill(['id' => $vehicle->id, 'demo_source_id' => $source->id, 'advertise' => $data['advertise'] ? 'yes' : 'no', 'price_check' => $data['advertise'] ? '' : 'x', 'stocking_balance' => null, 'stock_provision' => null, 'trade_in' => 'no', 'trade_in_contact_id' => null, 'xero_tracking' => []])->save();
                $names = [];
                foreach (VehiclePhotos::names($source) as $name) {
                    if (filter_var($name, FILTER_VALIDATE_URL) && in_array(strtolower((string) parse_url($name, PHP_URL_SCHEME)), ['http', 'https'], true)) {
                        $names[] = $name;

                        continue;
                    }
                    if ($name !== basename($name) || ! preg_match('/\.(jpe?g|png|webp)$/i', $name)) {
                        continue;
                    }
                    $disk = VehiclePhotos::managed($name) ? 'local' : 'legacy_uploads';
                    $path = $disk === 'local' ? VehiclePhotos::path($source, $name) : 'sys_dealers/'.$dealer->id.'/cars/'.$source->id.'/'.$name;
                    if (! Storage::disk($disk)->exists($path)) {
                        continue;
                    }
                    $newName = 'uploader-'.Str::uuid().'.'.strtolower(pathinfo($name, PATHINFO_EXTENSION));
                    $target = VehiclePhotos::path($vehicle, $newName);
                    $files[] = $target;
                    if (! Storage::disk('local')->put($target, Storage::disk($disk)->get($path))) {
                        throw new \RuntimeException('Unable to copy the vehicle photos.');
                    }
                    $names[] = $newName;
                }
                VehiclePhotos::writeOrder($vehicle->load('extra'), $names);
                app(LinkSoldVehicle::class)->handle($vehicle, $contact, $source->id);
                app(RecordVehicleRetailPrice::class)->handle($vehicle, '0', $actor, created: true);
                app(PrepareVehiclePurchaseBill::class)->handle($vehicle->id, $actor);

                return $vehicle;
            });
        } catch (Throwable $exception) {
            if ($files) {
                Storage::disk('local')->delete($files);
            }
            throw $exception;
        }
    }
}
