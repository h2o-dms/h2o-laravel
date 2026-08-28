<?php

namespace App\Sales;

final class LegacySaleChargeParser
{
    /** @return array<int, array{description:string,amount:float,vat_rate:float}> */
    public function parse(?string $json): array
    {
        $decoded = json_decode((string) $json, true);

        if (! is_array($decoded)) {
            return [];
        }

        if (! array_is_list($decoded)) {
            if (array_key_exists('amount', $decoded)) {
                $decoded = [$decoded];
            } else {
                $decoded = collect($decoded)
                    ->filter(fn (mixed $amount): bool => is_numeric($amount))
                    ->map(fn (mixed $amount, string $name): array => [
                        'name' => str_replace('_', ' ', $name),
                        'amount' => $amount,
                        'vatRate' => 0,
                    ])->values()->all();
            }
        }

        return collect($decoded)
            ->filter(fn (mixed $charge): bool => is_array($charge) && is_numeric($charge['amount'] ?? null))
            ->map(fn (array $charge): array => [
                'description' => trim((string) ($charge['name'] ?? $charge['description'] ?? 'Additional sale cost')),
                'amount' => (float) $charge['amount'],
                'vat_rate' => (float) ($charge['vatRate'] ?? $charge['vat_rate'] ?? 0),
            ])
            ->values()
            ->all();
    }
}
