<?php

namespace Database\Factories;

use App\Models\DeviceBrand;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DeviceBrand>
 */
class DeviceBrandFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            // Unique suffix: name_normalized is unique.
            'name' => fake()->randomElement(['Samsung', 'Motorola', 'Lenovo', 'Dell', 'Asus', 'Acer', 'Philips', 'Noblex', 'BGH', 'Exo']).' '.fake()->unique()->bothify('??##'),
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }
}
