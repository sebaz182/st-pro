<?php

namespace Database\Factories;

use App\Enums\ClientType;
use App\Enums\DocumentType;
use App\Models\Client;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Client>
 */
class ClientFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'type' => ClientType::Individual,
            'name' => fake()->firstName().' '.fake()->lastName(),
            'document_type' => DocumentType::Dni,
            'document_number' => (string) fake()->numberBetween(12000000, 48000000),
            'tax_condition' => null,
            // Buenos Aires mobile, valid for libphonenumber: +54 9 11 XXXX-XXXX.
            'mobile_phone' => '11 '.fake()->numberBetween(2000, 7999).'-'.fake()->numerify('####'),
            'phone' => null,
            'email' => fake()->unique()->safeEmail(),
            'address' => fake()->streetAddress(),
            'city' => fake()->randomElement(['Buenos Aires', 'Córdoba', 'Rosario', 'Mendoza', 'La Plata', 'San Miguel de Tucumán']),
            'notes' => null,
        ];
    }

    public function business(): static
    {
        return $this->state(fn () => [
            'type' => ClientType::Business,
            'name' => fake()->randomElement(['Estudio', 'Ferretería', 'Distribuidora', 'Panadería', 'Consultora']).' '.fake()->lastName().' S.R.L.',
            'document_type' => DocumentType::Cuit,
            'document_number' => '30'.fake()->numerify('########').fake()->randomDigit(),
            'phone' => fake()->numerify('011 ####-####'),
        ]);
    }

    public function withoutMobile(): static
    {
        return $this->state(fn () => ['mobile_phone' => null]);
    }

    public function withEmail(?string $email = null): static
    {
        return $this->state(fn () => ['email' => $email ?? fake()->unique()->safeEmail()]);
    }
}
