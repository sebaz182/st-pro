<?php

namespace App\Actions\Catalog;

use App\Models\DeviceType;
use Illuminate\Support\Str;

/**
 * Creates or edits a device type. Accessories are a list of texts; the
 * checklist is a list of {key, label} whose key is stable: an item that comes
 * with a key the type already has keeps it (renaming never changes it), a new
 * item gets a unique slug of its label.
 */
class SaveDeviceType
{
    /**
     * @param  array<string, mixed>  $data  name, requires_imei, sort_order, is_active, accessory_options, intake_checklist
     */
    public function handle(?DeviceType $type, array $data): DeviceType
    {
        $type ??= new DeviceType;

        if (array_key_exists('accessory_options', $data)) {
            $data['accessory_options'] = $this->accessories($data['accessory_options'] ?? []);
        }

        if (array_key_exists('intake_checklist', $data)) {
            $data['intake_checklist'] = $this->checklist($type, $data['intake_checklist'] ?? []);
        }

        $type->fill($data)->save();

        return $type;
    }

    /**
     * @param  list<string>  $items
     * @return list<string>
     */
    private function accessories(array $items): array
    {
        $seen = [];

        foreach ($items as $item) {
            $item = trim((string) $item);

            if ($item !== '') {
                $seen[mb_strtolower($item)] ??= $item;
            }
        }

        return array_values($seen);
    }

    /**
     * @param  list<array{key?: string|null, label: string}>  $items
     * @return list<array{key: string, label: string}>
     */
    private function checklist(DeviceType $type, array $items): array
    {
        $known = collect($type->intake_checklist ?? [])->pluck('key')->filter()->all();
        $taken = [];
        $result = [];

        // Keys the type already has are reserved first, so a new item never takes one of them.
        foreach ($items as $item) {
            $key = $item['key'] ?? null;

            if (is_string($key) && in_array($key, $known, true) && ! in_array($key, $taken, true)) {
                $taken[] = $key;
            }
        }

        $reserved = [...$known, ...$taken];
        $used = [];

        foreach ($items as $item) {
            $label = trim((string) $item['label']);
            $key = $item['key'] ?? null;

            if (! (is_string($key) && in_array($key, $known, true) && ! in_array($key, $used, true))) {
                $key = $this->uniqueKey($label, [...$reserved, ...$used]);
            }

            $used[] = $key;
            $result[] = ['key' => $key, 'label' => $label];
        }

        return $result;
    }

    /**
     * @param  list<string>  $taken
     */
    private function uniqueKey(string $label, array $taken): string
    {
        $base = Str::limit(Str::slug($label, '_'), 40, '') ?: 'item';
        $key = $base;
        $n = 2;

        while (in_array($key, $taken, true)) {
            $key = $base.'_'.$n++;
        }

        return $key;
    }
}
