<?php

namespace Database\Factories;

use App\Models\Quote;
use App\Models\QuoteLine;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<QuoteLine>
 */
class QuoteLineFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $quantity = fake()->randomElement(['1.00', '1.00', '2.00']);
        $unitPrice = fake()->randomElement(['8500.00', '12000.00', '18500.00', '25000.00']);

        return [
            'quote_id' => Quote::factory(),
            'kind' => 'part',
            'description' => fake()->randomElement([
                'Conector de carga',
                'Módulo de pantalla',
                'Batería original',
                'Disco sólido 240 GB',
                'Pasta térmica y limpieza interna',
            ]),
            'quantity' => $quantity,
            'unit_price' => $unitPrice,
            'line_total' => number_format(round((float) $quantity * (float) $unitPrice, 2), 2, '.', ''),
            'sort_order' => 0,
        ];
    }

    public function labor(string $description = 'Mano de obra'): static
    {
        return $this->state(fn () => ['kind' => 'labor', 'description' => $description]);
    }

    public function part(): static
    {
        return $this->state(fn () => ['kind' => 'part']);
    }

    public function other(string $description = 'Flete y gestión'): static
    {
        return $this->state(fn () => ['kind' => 'other', 'description' => $description]);
    }

    /** Sets quantity and unit price and keeps line_total consistent. */
    public function priced(string $quantity, string $unitPrice): static
    {
        return $this->state(fn () => [
            'quantity' => $quantity,
            'unit_price' => $unitPrice,
            'line_total' => number_format(round((float) $quantity * (float) $unitPrice, 2), 2, '.', ''),
        ]);
    }
}
