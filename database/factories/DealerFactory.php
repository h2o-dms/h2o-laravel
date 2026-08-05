<?php

namespace Database\Factories;

use App\Models\Dealer;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Dealer>
 */
class DealerFactory extends Factory
{
    protected $model = Dealer::class;

    public function definition(): array
    {
        return [
            'name' => fake()->company(),
            'address' => [],
            'email' => fake()->unique()->companyEmail(),
            'contact_number' => fake()->phoneNumber(),
            'status' => 'active',
            'invoice' => [],
            'currency' => 'EUR',
        ];
    }
}
