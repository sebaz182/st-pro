<?php

namespace Database\Factories;

use App\Models\CommonFault;
use App\Models\DeviceType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CommonFault>
 */
class CommonFaultFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->randomElement(['No enciende', 'Pantalla rota', 'No carga', 'Se mojó', 'Lento', 'No da imagen', 'Se reinicia solo']),
            'device_type_id' => null,
            'sort_order' => fake()->numberBetween(0, 100),
            'is_active' => true,
        ];
    }

    public function forType(DeviceType|int|null $type = null): static
    {
        return $this->state(fn () => [
            'device_type_id' => $type instanceof DeviceType ? $type->id : ($type ?? DeviceType::factory()),
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }
}
