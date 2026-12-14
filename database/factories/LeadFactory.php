<?php

namespace Database\Factories;

use App\Models\Dealer;
use App\Models\Lead;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Lead>
 */
class LeadFactory extends Factory
{
    protected $model = Lead::class;

    public function definition(): array
    {
        return [
            'email' => fake()->safeEmail(),
            'first_name' => fake()->firstName(),
            'last_name' => fake()->lastName(),
            'phone_number' => fake()->phoneNumber(),
            'status' => 'active',
            'source' => 'website',
            'address' => [],
            'created_date' => now(),
            'custom' => [],
            'mobile_number' => fake()->phoneNumber(),
        ];
    }

    public function forDealer(Dealer|int $dealer): static
    {
        return $this->state(fn (): array => [
            'dealer_id' => $dealer instanceof Dealer ? $dealer->getKey() : $dealer,
        ]);
    }
}
