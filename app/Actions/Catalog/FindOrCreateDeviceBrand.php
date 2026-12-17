<?php

namespace App\Actions\Catalog;

use App\Models\DeviceBrand;
use App\Support\ClientNameNormalizer;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * On the fly creation of a brand (device form, intake): deduplicated by the
 * normalized name, also against deactivated brands, which are reactivated.
 * Check $brand->wasRecentlyCreated to know if it is new.
 */
class FindOrCreateDeviceBrand
{
    public function handle(string $name): DeviceBrand
    {
        $name = trim($name);
        $normalized = ClientNameNormalizer::normalize($name);

        $brand = DeviceBrand::query()->where('name_normalized', $normalized)->first();

        if ($brand === null) {
            try {
                return DeviceBrand::create(['name' => $name, 'is_active' => true]);
            } catch (UniqueConstraintViolationException) {
                // Another request created it between the search and the insert.
                $brand = DeviceBrand::query()->where('name_normalized', $normalized)->firstOrFail();
            }
        }

        if (! $brand->is_active) {
            $brand->update(['is_active' => true]);
        }

        return $brand;
    }
}
