<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Integrations\XeroAccountCodes;
use App\Integrations\XeroAccountMappings;
use App\Integrations\XeroAccountingClient;
use App\Models\Cost;
use App\Models\Integration;
use App\Models\VatType;
use App\Models\VehicleType;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class XeroMappingsController extends Controller
{
    public function __construct(private XeroAccountMappings $mappings, private XeroAccountingClient $client) {}

    public function index(): Response
    {
        Gate::authorize('updateAny', Integration::class);

        return Inertia::render('App/Xero/Mappings');
    }

    public function catalogue(): Response
    {
        Gate::authorize('updateAny', Integration::class);

        return Inertia::render('App/Xero/Catalogue');
    }

    public function data(Request $request): JsonResponse
    {
        Gate::authorize('updateAny', Integration::class);
        $dealer = $request->user()->dealer_id;
        $catalogue = $this->client->catalogue($dealer);
        $tenant = $catalogue['tenant'];
        $configuration = $this->mappings->configuration($dealer, $tenant);
        $choices = XeroAccountCodes::choices($catalogue['accounts']);
        $items = $this->items($dealer)->map(function ($item, $scope) use ($configuration, $choices, $catalogue): array {
            return $item + [
                'scope' => $scope,
                'codes' => $configuration[$scope] ?? [],
                'defaults' => (object) ($configuration['defaults-'.$scope] ?? []),
                'allowed' => $this->allowed($scope, $choices, $catalogue['accounts']),
            ];
        })->values();
        $savedVat = $this->mappings->partsVat($dealer, $tenant, $configuration);
        $vat = $this->partsRates($dealer)->map(fn (VatType $rate) => [
            'id' => $rate->id, 'name' => $rate->name, 'rate' => $rate->rate,
            'selected' => $savedVat[$rate->id] ?? '',
            'options' => array_values(array_map(fn ($tax) => ['code' => $tax['TaxType'], 'name' => $tax['Name']],
                $this->matchingTaxes($catalogue['rates'], $rate))),
        ])->values();

        return response()->json(['tenant' => $tenant, 'items' => $items, 'vat' => $vat, 'choices' => $choices]);
    }

    public function update(Request $request): JsonResponse
    {
        Gate::authorize('updateAny', Integration::class);
        $data = $request->validate([
            'tenant' => ['required', 'uuid'], 'scope' => ['required', 'string', 'max:32'],
            'codes' => ['sometimes', 'array', 'list', 'max:500'], 'codes.*' => ['string', 'max:50', 'distinct'],
            'defaults' => ['sometimes', 'array', 'max:5'], 'defaults.*' => ['nullable', 'string', 'max:50'],
            'vat' => ['sometimes', 'array', 'max:500'], 'vat.*' => ['nullable', 'string', 'max:50'],
        ]);
        $dealer = $request->user()->dealer_id;
        $catalogue = $this->client->catalogue($dealer);
        $tenant = $catalogue['tenant'];
        abort_unless($data['tenant'] === $tenant, 422, 'The Xero organisation changed. Refresh accounts.');
        $scope = $data['scope'];

        if ($scope === 'parts-vat') {
            $rates = $this->partsRates($dealer)->keyBy('id');
            $vat = array_map(fn ($value) => $value ?? '', $data['vat'] ?? []);
            foreach ($vat as $id => $tax) {
                if (! $rates->has($id) || ($tax !== '' && ! in_array($tax, array_column($this->matchingTaxes($catalogue['rates'], $rates[$id]), 'TaxType'), true))) {
                    throw ValidationException::withMessages(['vat' => 'Select an active purchase VAT rate of the same percentage.']);
                }
            }
            $existing = $this->mappings->configuration($dealer, $tenant)['parts-vat'] ?? [];
            $this->mappings->save($dealer, $tenant, $scope, array_replace($existing, $vat));

            return response()->json(['message' => 'Parts VAT mappings saved.']);
        }

        $item = $this->items($dealer)->get($scope);
        abort_unless($item, 404);
        $choices = XeroAccountCodes::choices($catalogue['accounts']);
        $allowed = array_column($this->allowed($scope, $choices, $catalogue['accounts']), 'code');
        $codes = $data['codes'] ?? [];
        $defaults = array_filter($data['defaults'] ?? [], fn ($code) => filled($code));
        if (array_diff($codes, $allowed) || (str_starts_with($scope, 'cost-') && count($codes) > 1)) {
            throw ValidationException::withMessages(['codes' => 'Select active accounts allowed for this mapping.']);
        }
        foreach ($defaults as $key => $code) {
            $field = ((array) $item['fields'])[$key][1] ?? '';
            if (! in_array($code, array_column($choices[$field] ?? [], 'code'), true) || ($codes && ! in_array($code, $codes, true))) {
                throw ValidationException::withMessages(['defaults' => 'A default account must be active, match the operation and belong to the allowed accounts.']);
            }
        }
        DB::transaction(function () use ($dealer, $tenant, $scope, $codes, $defaults): void {
            $this->mappings->save($dealer, $tenant, $scope, $codes);
            $this->mappings->save($dealer, $tenant, 'defaults-'.$scope, $defaults);
        });

        return response()->json(['message' => 'Xero mappings saved.']);
    }

    private function items(int $dealer): Collection
    {
        $items = collect(['parts' => ['name' => 'Parts', 'kind' => 'parts', 'fields' => XeroAccountMappings::PART_DEFAULTS]]);
        $types = VehicleType::query()->forDealer($dealer)->where('status', '!=', 'deleted')->orderBy('name')->get(['id', 'name', 'type']);
        foreach ($types as $type) {
            $items['vehicle-'.$type->id] = ['name' => $type->name ?: $type->type, 'kind' => 'vehicle', 'fields' => XeroAccountMappings::VEHICLE_DEFAULTS];
        }
        $costs = Cost::query()->forDealer($dealer)->where('status', '!=', 'deleted')
            ->whereNotIn('category_key', ['administration', 'quote_add_on'])->orderBy('name')->get(['id', 'name']);
        foreach ($costs as $cost) {
            $items['cost-'.$cost->id] = ['name' => $cost->name, 'kind' => 'cost', 'fields' => (object) []];
        }

        return $items;
    }

    private function allowed(string $scope, array $choices, array $accounts): array
    {
        if ($scope === 'parts') {
            $codes = collect(XeroAccountMappings::PART_DEFAULTS)->flatMap(fn ($field) => array_column($choices[$field[1]], 'code'))->all();
        } else {
            $codes = array_column($choices['trade_ins'], 'code');
            if (str_starts_with($scope, 'cost-')) {
                $codes = [...$codes, ...array_column($choices['taxes_and_charges'], 'code')];
            }
        }

        return collect($accounts)->filter(fn ($row) => in_array((string) ($row['Code'] ?? ''), $codes, true))
            ->sortBy('Name', SORT_NATURAL | SORT_FLAG_CASE)
            ->map(fn ($row) => ['code' => (string) $row['Code'], 'name' => $row['Name']])->values()->all();
    }

    private function partsRates(int $dealer): Collection
    {
        return VatType::query()->forDealer($dealer)->where('status', 'active')->where('type', 'purchases')
            ->where('parts', true)->orderBy('name')->get(['id', 'name', 'rate']);
    }

    private function matchingTaxes(array $taxes, VatType $rate): array
    {
        return array_filter($taxes, fn ($tax) => XeroAccountMappings::purchaseTax($tax)
            && abs((float) ($tax['EffectiveRate'] ?? $tax['DisplayTaxRate'] ?? -1) - (float) $rate->rate) < 0.001);
    }
}
