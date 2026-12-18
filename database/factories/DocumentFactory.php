<?php

namespace Database\Factories;

use App\Models\Document;
use App\Models\WorkOrder;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Only the row: the file is not written to disk (tests that serve it use Storage::fake()).
 *
 * @extends Factory<Document>
 */
class DocumentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'documentable_type' => 'work_order',
            'documentable_id' => WorkOrder::factory(),
            'type' => 'intake_receipt',
            'path' => 'documents/work-orders/1/'.Str::uuid().'.pdf',
            'sha256' => hash('sha256', Str::random(32)),
            'size' => fake()->numberBetween(20_000, 200_000),
            'snapshot' => [],
            'created_by' => null,
        ];
    }

    public function forWorkOrder(WorkOrder $workOrder): static
    {
        return $this->state(fn () => [
            'documentable_type' => 'work_order',
            'documentable_id' => $workOrder->id,
            'path' => "documents/work-orders/{$workOrder->id}/".Str::uuid().'.pdf',
        ]);
    }
}
