<?php

namespace App\Integrations;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class MotorcheckClient
{
    /** @return array<string, mixed> */
    public function lookup(string $registration, string $username, string $apiKey): array
    {
        $registration = preg_replace('/[^A-Za-z0-9]/', '', $registration) ?? '';

        try {
            $response = Http::acceptJson()
                ->timeout((int) config('services.motorcheck.timeout', 15))
                ->get(
                    rtrim((string) config('services.motorcheck.base_url'), '/')
                        .'/vehicle/reg/'.rawurlencode($registration).'/identity/vin',
                    [
                        'format' => 'json',
                        '_username' => $username,
                        '_api_key' => $apiKey,
                    ],
                );
        } catch (ConnectionException) {
            throw new MotorcheckLookupException('Motorcheck is currently unavailable. Please try again.');
        }

        $vehicle = $response->json('vehicle');

        if (! $response->successful() || ! is_array($vehicle)) {
            throw new MotorcheckLookupException('Motorcheck could not find a vehicle for this registration.');
        }

        return $vehicle;
    }
}
