<?php

namespace Database\Factories;

use App\Models\DeviceType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DeviceType>
 */
class DeviceTypeFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->randomElement(['Parlante', 'Cámara', 'Router', 'Drone', 'Smartwatch', 'Proyector', 'Auriculares', 'Scanner', 'Notebook gamer', 'Microondas']).' '.fake()->unique()->numerify('###'),
            'accessory_options' => ['Cargador', 'Cable', 'Funda'],
            'intake_checklist' => [
                ['key' => 'enciende', 'label' => 'Enciende'],
                ['key' => 'pantalla', 'label' => 'Pantalla'],
            ],
            'requires_imei' => false,
            'sort_order' => fake()->numberBetween(0, 100),
            'is_active' => true,
        ];
    }

    public function phone(): static
    {
        return $this->state(fn () => [
            'name' => 'Celular '.fake()->unique()->numerify('###'),
            'accessory_options' => ['Chip', 'Tarjeta SD', 'Funda', 'Cargador', 'Cable'],
            'intake_checklist' => [
                ['key' => 'enciende', 'label' => 'Enciende'],
                ['key' => 'pantalla', 'label' => 'Pantalla'],
                ['key' => 'tactil', 'label' => 'Táctil'],
                ['key' => 'carga', 'label' => 'Carga'],
                ['key' => 'senal', 'label' => 'Señal'],
            ],
            'requires_imei' => true,
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }
}
