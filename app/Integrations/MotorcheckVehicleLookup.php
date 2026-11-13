<?php

namespace App\Integrations;

use App\Models\Dealer;
use App\Models\Vehicle;
use App\Models\VehicleModel;
use App\Vehicles\VehicleCatalogueTypes;
use App\Vehicles\VehicleStatus;
use Illuminate\Support\Carbon;

class MotorcheckVehicleLookup
{
    public function __construct(
        private readonly DealerIntegrationSettings $settings,
        private readonly MotorcheckClient $client,
    ) {}

    /**
     * @return array{registration:string,vehicle:array<string,mixed>,existing_vehicle:array<string,mixed>|null}
     */
    public function lookup(int $dealerId, string $registration, ?int $excludeVehicleId = null): array
    {
        $credentials = $this->settings->motorcheckCredentials($dealerId);

        if ($credentials === null) {
            throw new MotorcheckLookupException('Motorcheck is not enabled or its credentials are incomplete.');
        }

        $normalizedRegistration = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $registration) ?? '');
        $vehicle = $this->client->lookup(
            $normalizedRegistration,
            $credentials['username'],
            $credentials['password'],
        );

        return [
            'registration' => $normalizedRegistration,
            'vehicle' => $this->mapVehicle($vehicle, $normalizedRegistration, $dealerId),
            'existing_vehicle' => $this->existingVehicle($dealerId, $normalizedRegistration, $excludeVehicleId),
        ];
    }

    private function mapVehicle(array $vehicle, string $registration, int $dealerId): array
    {
        $dealerTypes = Dealer::query()->find($dealerId, ['id', 'vehicle_catalogue_types'])?->vehicle_catalogue_types ?? [];
        $catalogue = app(VehicleCatalogueTypes::class);
        $match = VehicleModel::matchNames($this->text($vehicle, 'make'), $this->text($vehicle, 'model'), $dealerId);
        $make = $match?->make ?? $this->text($vehicle, 'make');
        $model = $match?->name ?? $this->text($vehicle, 'model');
        $modelId = $match?->id;
        $firstRegistration = $this->date($vehicle, 'reg_date')
            ?? $this->date($vehicle, 'reg_date_ie');
        $irishRegistration = $this->date($vehicle, 'reg_date_ie');
        $previousRegistration = $this->text($vehicle, 'previous_reg');
        $imported = $previousRegistration !== ''
            || $irishRegistration === null
            || ($firstRegistration !== null && $irishRegistration !== $firstRegistration);

        return [
            'chassis' => $this->text($vehicle, 'chassis_no'),
            'model_id' => $modelId ? (int) $modelId : null,
            'make_name' => $make,
            'model_name' => $model,
            'trim' => $this->text($vehicle, 'version'),
            'colour' => $this->text($vehicle, 'colour'),
            'engine' => $this->text($vehicle, 'engine_cc'),
            'emissions' => $this->emissions($vehicle),
            'body' => $catalogue->match('bodies', $this->text($vehicle, 'body'), $dealerTypes),
            'year' => $this->yearCode($vehicle, $registration, $firstRegistration),
            'first_reg' => $firstRegistration,
            'nct_expiry' => $this->date($vehicle, 'NCT_expiry_date')
                ?? $this->date($vehicle, 'nct_expiry_date'),
            'fuel' => $catalogue->match('fuels', $this->text($vehicle, 'fuel'), $dealerTypes),
            'imported' => $imported,
            'original_registration' => $previousRegistration !== ''
                ? $previousRegistration
                : ($imported && $irishRegistration === null ? $registration : null),
            'owners' => $this->integer($vehicle, 'no_of_owners'),
            'doors' => $this->integer($vehicle, 'doors'),
            'bhp' => $this->integer($vehicle, 'bhp'),
            'seats' => $this->integer($vehicle, 'seats'),
            'transmission' => match (strtoupper($this->text($vehicle, 'transmission'))) {
                'M', 'MANUAL' => 'Manual', 'A', 'AUTOMATIC' => 'Automatic',
                default => $this->text($vehicle, 'transmission'),
            },
        ];
    }

    private function yearCode(array $vehicle, string $registration, ?string $registrationDate): ?int
    {
        if (preg_match('/^(\d{2,3})[A-Z]/', $registration, $matches) === 1) {
            return (int) $matches[1];
        }

        $year = (int) ($vehicle['year_of_manufacture'] ?? 0);

        if ($year <= 0) {
            return null;
        }

        $shortYear = $year % 100;

        if ($shortYear <= 12) {
            return $shortYear;
        }

        $month = $registrationDate ? (int) Carbon::parse($registrationDate)->format('n') : 1;

        return (int) sprintf('%02d%d', $shortYear, $month > 6 ? 2 : 1);
    }

    private function emissions(array $vehicle): string
    {
        $value = $vehicle['co2_emissions'] ?? $vehicle['co2'] ?? null;

        if (! is_numeric($value)) {
            return '';
        }

        return rtrim(rtrim(number_format(round((float) $value, 2), 2, '.', ''), '0'), '.');
    }

    private function date(array $vehicle, string $key): ?string
    {
        $value = trim((string) ($vehicle[$key] ?? ''));

        if ($value === '') {
            return null;
        }

        foreach (['Y-m-d', 'd/m/Y', 'd-m-Y', 'Y/m/d'] as $format) {
            try {
                $date = Carbon::createFromFormat('!'.$format, $value);

                if ($date !== false) {
                    return $date->format('Y-m-d');
                }
            } catch (\Throwable) {
            }
        }

        try {
            return Carbon::parse($value)->format('Y-m-d');
        } catch (\Throwable) {
            return null;
        }
    }

    private function text(array $vehicle, string $key): string
    {
        return trim((string) ($vehicle[$key] ?? ''));
    }

    private function integer(array $vehicle, string $key): ?int
    {
        return is_numeric($vehicle[$key] ?? null) ? (int) round((float) $vehicle[$key]) : null;
    }

    private function existingVehicle(int $dealerId, string $registration, ?int $excludeVehicleId): ?array
    {
        $vehicle = Vehicle::query()
            ->where('dealer_id', $dealerId)
            ->whereIn('status', VehicleStatus::inventoryCycleValues())
            ->when($excludeVehicleId, fn ($query) => $query->whereKeyNot($excludeVehicleId))
            ->get(['id', 'registration', 'status', 'archive'])
            ->first(fn (Vehicle $vehicle): bool => strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $vehicle->registration) ?? '') === $registration
            );

        if (! $vehicle) {
            return null;
        }

        return [
            'id' => (int) $vehicle->getKey(),
            'registration' => $vehicle->registration,
            'is_stock_vehicle' => $vehicle->isCurrentStock(),
            'url' => route('app.vehicles.show', $vehicle),
        ];
    }
}
