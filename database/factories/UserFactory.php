<?php

namespace Database\Factories;

use App\Models\Dealer;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'password' => static::$password ??= Hash::make('password'),
            'password_reset_required' => false,
            'status' => 'active',
            'first_name' => fake()->firstName(),
            'last_name' => fake()->lastName(),
            'colour' => '#20A8C1',
            'admin_status' => null,
            'can_access_admin' => false,
            'admin_permissions' => [],
        ];
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function forDealer(Dealer|int $dealer): static
    {
        return $this->state(fn (array $attributes) => [
            'dealer_id' => $dealer instanceof Dealer ? $dealer->getKey() : $dealer,
        ]);
    }
}
