<?php

namespace Database\Factories;

use App\Models\WorkOrder;
use App\Models\WorkOrderNote;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WorkOrderNote>
 */
class WorkOrderNoteFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'work_order_id' => WorkOrder::factory(),
            'body' => fake()->randomElement([
                'El cliente pidió que se priorice, necesita el equipo para trabajar.',
                'Se llamó y no atendió, se reintenta mañana.',
                'Tiene humedad en la placa, revisar con lupa.',
                'Falta pedir el repuesto al proveedor.',
            ]),
        ];
    }
}
