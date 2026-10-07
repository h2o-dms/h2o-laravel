<?php

namespace App\Integrations;

use App\Models\Option;
use App\Models\Vehicle;
use App\Models\VehicleModel;
use App\Vehicles\VehicleStatus;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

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
            'vehicle' => $this->mapVehicle($vehicle, $normalizedRegistration),
            'existing_vehicle' => $this->existingVehicle($dealerId, $normalizedRegistration, $excludeVehicleId),
        ];
    }

    /** @param array<string, mixed> $vehicle */
    private function mapVehicle(array $vehicle, string $registration): array
    {
        $models = VehicleModel::query()->selectable()->get();
        $make = $this->matchMake($models, $this->text($vehicle, 'make'));
        $model = $this->matchModel($models, $make, $this->text($vehicle, 'model'));
        $modelId = $models->first(fn (VehicleModel $option): bool => strcasecmp($option->make, $make) === 0
            && strcasecmp($option->name, $model) === 0
        )?->getKey();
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
            'body' => $this->mappedOption('body types', $this->text($vehicle, 'body')),
            'year' => $this->yearCode($vehicle, $registration, $firstRegistration),
            'first_reg' => $firstRegistration,
            'nct_expiry' => $this->date($vehicle, 'NCT_expiry_date')
                ?? $this->date($vehicle, 'nct_expiry_date'),
            'fuel' => $this->mappedOption('fuel types', $this->text($vehicle, 'fuel')),
            'imported' => $imported,
            'original_registration' => $previousRegistration !== ''
                ? $previousRegistration
                : ($imported && $irishRegistration === null ? $registration : null),
            'owners' => $this->integer($vehicle, 'no_of_owners'),
            'doors' => $this->integer($vehicle, 'doors'),
            'bhp' => $this->integer($vehicle, 'bhp'),
            'seats' => $this->integer($vehicle, 'seats'),
            'transmission' => $this->text($vehicle, 'transmission'),
        ];
    }

    /** @param Collection<int, VehicleModel> $models */
    private function matchMake(Collection $models, string $make): string
    {
        return (string) ($models
            ->first(fn (VehicleModel $model): bool => strcasecmp($model->make, $make) === 0
                || strcasecmp((string) $model->motorcheck_make, $make) === 0)
            ?->make ?? $make);
    }

    /** @param Collection<int, VehicleModel> $models */
    private function matchModel(Collection $models, string $make, string $model): string
    {
        return (string) ($models
            ->first(fn (VehicleModel $option): bool => strcasecmp($option->make, $make) === 0
                && (strcasecmp($option->name, $model) === 0 || strcasecmp((string) $option->motorcheck_model, $model) === 0)
            )?->name ?? $model);
    }

    private function mappedOption(string $title, string $value): string
    {
        if ($value === '') {
            return '';
        }

        $options = json_decode((string) Option::query()->where('title', $title)->value('value'), true);

        if (! is_array($options)) {
            return $value;
        }

        foreach ($options as $option) {
            if (! is_array($option) || ! is_string($option['name'] ?? null) || ($option['status'] ?? 'active') !== 'active') {
                continue;
            }

            $aliases = array_filter(array_map(
                'trim',
                explode(',', strtolower((string) ($option['motorcheck'] ?? ''))),
            ));
            $aliases[] = strtolower(trim($option['name']));

            if (in_array(strtolower(trim($value)), $aliases, true)) {
                return trim($option['name']);
            }
        }

        return $value;
    }

    /** @param array<string, mixed> $vehicle */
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

    /** @param array<string, mixed> $vehicle */
    private function emissions(array $vehicle): string
    {
        $value = $vehicle['co2_emissions'] ?? $vehicle['co2'] ?? null;

        if (! is_numeric($value)) {
            return '';
        }

        return rtrim(rtrim(number_format(round((float) $value, 2), 2, '.', ''), '0'), '.');
    }

    /** @param array<string, mixed> $vehicle */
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
                // Try the next known Motorcheck format.
            }
        }

        try {
            return Carbon::parse($value)->format('Y-m-d');
        } catch (\Throwable) {
            return null;
        }
    }

    /** @param array<string, mixed> $vehicle */
    private function text(array $vehicle, string $key): string
    {
        return trim((string) ($vehicle[$key] ?? ''));
    }

    /** @param array<string, mixed> $vehicle */
    private function integer(array $vehicle, string $key): ?int
    {
        return is_numeric($vehicle[$key] ?? null) ? (int) round((float) $vehicle[$key]) : null;
    }

    /** @return array{id:int,registration:string,url:string}|null */
    private function existingVehicle(int $dealerId, string $registration, ?int $excludeVehicleId): ?array
    {
        $vehicle = Vehicle::query()
            ->where('dealer_id', $dealerId)
            ->whereIn('status', VehicleStatus::inventoryCycleValues())
            ->when($excludeVehicleId, fn ($query) => $query->whereKeyNot($excludeVehicleId))
            ->get(['id', 'registration'])
            ->first(fn (Vehicle $vehicle): bool => strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $vehicle->registration) ?? '') === $registration
            );

        if (! $vehicle) {
            return null;
        }

        return [
            'id' => (int) $vehicle->getKey(),
            'registration' => $vehicle->registration,
            'url' => route('app.vehicles.show', $vehicle),
        ];
    }
}
