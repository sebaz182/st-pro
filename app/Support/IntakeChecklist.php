<?php

namespace App\Support;

use App\Enums\ChecklistResult;
use App\Models\DeviceType;
use App\Models\WorkOrder;

/**
 * The intake checklist of a work order is a snapshot: label and key are
 * copied from the device type, so changing the type's list later does not
 * alter old work orders.
 */
final class IntakeChecklist
{
    /**
     * Items of the checklist of a device type.
     *
     * @return list<array{key: string, label: string}>
     */
    public static function templateOf(?DeviceType $type): array
    {
        return self::normalize($type?->intake_checklist ?? []);
    }

    /**
     * Items of the checklist already saved in a work order.
     *
     * @return list<array{key: string, label: string}>
     */
    public static function templateOfOrder(WorkOrder $order): array
    {
        return self::normalize($order->intake_checklist ?? []);
    }

    /**
     * Snapshot: every item of the template with the result and the note that
     * came in the input (keys that are not in the template are ignored).
     *
     * @param  list<array{key: string, label: string}>  $template
     * @param  array<int|string, mixed>  $input  list of {key, result, note}
     * @return list<array{key: string, label: string, result: string|null, note: string|null}>
     */
    public static function build(array $template, array $input): array
    {
        $byKey = [];

        foreach ($input as $item) {
            if (is_array($item) && is_string($item['key'] ?? null)) {
                $byKey[$item['key']] = $item;
            }
        }

        return array_map(function (array $entry) use ($byKey) {
            $given = $byKey[$entry['key']] ?? [];
            $result = is_string($given['result'] ?? null) ? ChecklistResult::tryFrom($given['result']) : null;
            $note = is_string($given['note'] ?? null) ? trim($given['note']) : '';

            return [
                'key' => $entry['key'],
                'label' => $entry['label'],
                'result' => $result?->value,
                'note' => $note === '' ? null : $note,
            ];
        }, $template);
    }

    /**
     * @param  array<int|string, mixed>  $items
     * @return list<array{key: string, label: string}>
     */
    private static function normalize(array $items): array
    {
        $template = [];

        foreach ($items as $item) {
            if (is_array($item) && is_string($item['key'] ?? null) && is_string($item['label'] ?? null)) {
                $template[] = ['key' => $item['key'], 'label' => $item['label']];
            }
        }

        return $template;
    }
}
