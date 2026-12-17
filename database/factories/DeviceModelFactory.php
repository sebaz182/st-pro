<?php

namespace Database\Factories;

use App\Models\DeviceBrand;
use App\Models\DeviceModel;
use App\Models\DeviceType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DeviceModel>
 */
class DeviceModelFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'device_brand_id' => DeviceBrand::factory(),
            'device_type_id' => DeviceType::factory(),
            'name' => fake()->randomElement(['Galaxy A', 'Moto G', 'IdeaPad ', 'Inspiron ', 'Aspire ']).fake()->unique()->numberBetween(10, 999),
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }
}
