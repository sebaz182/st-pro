<?php

namespace App\Actions\Settings;

use App\Support\AppSettings;
use Illuminate\Support\Facades\DB;

/**
 * Saves the workshop parameters (each one is logged by the Setting model).
 * "Next number" raises the work order sequence when it is higher than the
 * current one; it never lowers it (no gaps, no duplicates).
 */
class UpdateWorkshopSettings
{
    private const KEYS = [
        'work_order_prefix' => 'numbering.work_order_prefix',
        'work_order_start' => 'numbering.work_order_start',
        'diagnosis_fee' => 'workshop.diagnosis_fee',
        'intake_checklist_required' => 'workshop.intake_checklist_required',
        'label_width_mm' => 'workshop.label_width_mm',
        'label_height_mm' => 'workshop.label_height_mm',
        'pickup_code_enabled' => 'workshop.pickup_code_enabled',
        'intake_terms' => 'workshop.intake_terms',
        'pickup_info' => 'workshop.pickup_info',
    ];

    /**
     * @param  array<string, mixed>  $data  validated
     */
    public function handle(array $data): void
    {
        DB::transaction(function () use ($data) {
            $settings = AppSettings::instance();

            foreach (self::KEYS as $field => $key) {
                if (! array_key_exists($field, $data)) {
                    continue;
                }

                $settings->set($key, $this->cast($field, $data[$field]));
            }

            if (isset($data['work_order_start'])) {
                $this->raiseSequence((int) $data['work_order_start']);
            }
        });
    }

    private function cast(string $field, mixed $value): mixed
    {
        return match ($field) {
            'work_order_start', 'label_width_mm', 'label_height_mm' => (int) $value,
            'diagnosis_fee' => round((float) $value, 2),
            'intake_checklist_required', 'pickup_code_enabled' => (bool) $value,
            default => $value,
        };
    }

    private function raiseSequence(int $next): void
    {
        $now = now();

        DB::table('sequences')->insertOrIgnore([
            'name' => 'work_orders',
            'last_value' => max(0, $next - 1),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $last = (int) DB::table('sequences')->where('name', 'work_orders')->lockForUpdate()->value('last_value');

        if ($next - 1 > $last) {
            DB::table('sequences')->where('name', 'work_orders')->update(['last_value' => $next - 1, 'updated_at' => $now]);
        }
    }
}
