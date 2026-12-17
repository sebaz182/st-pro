<?php

namespace App\Actions\Settings;

use App\Models\BusinessProfile;
use App\Support\AppSettings;
use App\Support\ThemePalette;
use Illuminate\Support\Facades\DB;

/**
 * Updates the business identity (single row). Takes the row with
 * lockForUpdate and creates it the first time. The default theme of the
 * users ("appearance.default_theme") is saved in the same transaction.
 * Changes are logged by the models ("settings" log).
 */
class UpdateBusinessProfile
{
    /**
     * @param  array<string, mixed>  $data  Validated business fields (no files).
     * @param  string|null  $defaultTheme  Value for "appearance.default_theme"; null leaves it untouched.
     */
    public function handle(array $data, ?string $defaultTheme = null): BusinessProfile
    {
        if (is_array($data['theme'] ?? null)) {
            $data['theme'] = ThemePalette::normalize($data['theme']);
        }

        return DB::transaction(function () use ($data, $defaultTheme) {
            $profile = BusinessProfile::lockedForUpdate();
            $profile->fill($data)->save();

            if ($defaultTheme !== null) {
                AppSettings::instance()->set('appearance.default_theme', $defaultTheme);
            }

            return $profile;
        });
    }
}
