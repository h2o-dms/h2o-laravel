<?php

namespace Database\Factories;

use App\Models\Contact;
use App\Models\Dealer;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Contact>
 */
class ContactFactory extends Factory
{
    protected $model = Contact::class;

    public function definition(): array
    {
        return [
            'kind' => 'person',
            'first_name' => fake()->firstName(),
            'last_name' => fake()->lastName(),
            'email' => fake()->unique()->safeEmail(),
            'alt_email' => null,
            'phone_number' => fake()->phoneNumber(),
            'status' => 'active',
            'address' => [],
            'gdpr' => [],
            'comms' => [],
            'type' => 'customer',
            'custom' => [],
        ];
    }

    public function forDealer(Dealer|int $dealer): static
    {
        return $this->state(fn (): array => [
            'dealer_id' => $dealer instanceof Dealer ? $dealer->getKey() : $dealer,
        ]);
    }
}
