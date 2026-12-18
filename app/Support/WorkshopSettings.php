<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Workshop parameters of the Taller tab (Step 4 and the quotes of Step 5). Marker
 * class of WorkshopSettingsPolicy and reader of the current values.
 */
final class WorkshopSettings
{
    /**
     * @return array<string, mixed>
     */
    public static function values(): array
    {
        $settings = AppSettings::instance();

        return [
            'work_order_prefix' => (string) $settings->get('numbering.work_order_prefix', 'OT-'),
            'work_order_start' => self::nextNumber(),
            'diagnosis_fee' => (float) $settings->get('workshop.diagnosis_fee', 0),
            'intake_checklist_required' => $settings->bool('workshop.intake_checklist_required'),
            'label_width_mm' => (int) $settings->get('workshop.label_width_mm', 62),
            'label_height_mm' => (int) $settings->get('workshop.label_height_mm', 29),
            'pickup_code_enabled' => $settings->bool('workshop.pickup_code_enabled', true),
            'intake_terms' => $settings->get('workshop.intake_terms'),
            'pickup_info' => $settings->get('workshop.pickup_info'),
            // Quotes (Step 5): copied into each draft when it is created, so changing them never alters a quote already made.
            'quote_prefix' => (string) $settings->get('numbering.quote_prefix', 'P-'),
            'diagnosis_fee_deductible' => $settings->bool('workshop.diagnosis_fee_deductible', true),
            'quote_validity_days' => max(1, (int) $settings->get('workshop.quote_validity_days', 15)),
            'vat_mode' => in_array($settings->get('workshop.vat_mode'), ['included', 'itemized'], true) ? $settings->get('workshop.vat_mode') : 'included',
            'vat_rate' => number_format((float) $settings->get('workshop.vat_rate', 21), 2, '.', ''),
            'prices_text' => $settings->get('workshop.prices_text'),
            'public_quote_decision' => $settings->bool('workshop.public_quote_decision', true),
        ];
    }

    /**
     * Last number already given (0 when none yet).
     */
    public static function lastNumber(): int
    {
        return (int) DB::table('sequences')->where('name', 'work_orders')->value('last_value');
    }

    /**
     * Number the next work order will get.
     */
    public static function nextNumber(): int
    {
        $row = DB::table('sequences')->where('name', 'work_orders')->value('last_value');

        return $row === null
            ? max(1, (int) AppSettings::instance()->get('numbering.work_order_start', 1))
            : (int) $row + 1;
    }
}
