<?php

namespace App\Actions\Settings;

use App\Models\BusinessProfile;
use App\Support\LogoProcessor;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Sets or removes the logo. PNG/JPG are re-encoded and SVG is sanitized
 * (LogoProcessor); the files go to the private disk with a random name that
 * also versions the URL. Old files are deleted only after the commit, and if
 * the transaction fails the files written by this call are removed.
 */
class UpdateBusinessLogo
{
    public const DISK = 'local';

    public function __construct(private readonly LogoProcessor $logos) {}

    /**
     * @param  UploadedFile|null  $logo  The new logo; null removes the current one.
     * @param  UploadedFile|null  $raster  PNG companion of an SVG logo (mails, PDF, favicon).
     */
    public function handle(?UploadedFile $logo, ?UploadedFile $raster = null): BusinessProfile
    {
        // Process before opening the transaction: an invalid file fails early.
        $newLogo = $logo ? $this->logos->process($logo) : null;
        $newRaster = $newLogo && $newLogo['extension'] === 'svg' && $raster
            ? $this->logos->processRaster($raster)
            : null;

        $written = [];

        try {
            return DB::transaction(function () use ($newLogo, $newRaster, &$written) {
                $profile = BusinessProfile::lockedForUpdate();
                $previous = array_filter([$profile->logo_path, $profile->logo_raster_path]);

                if ($newLogo !== null) {
                    $logoPath = $this->store($newLogo, $written);
                    $rasterPath = match (true) {
                        $newLogo['extension'] !== 'svg' => $logoPath,
                        $newRaster !== null => $this->store($newRaster, $written),
                        default => null,
                    };

                    $profile->forceFill(['logo_path' => $logoPath, 'logo_raster_path' => $rasterPath]);
                } else {
                    $profile->forceFill(['logo_path' => null, 'logo_raster_path' => null]);
                }

                $profile->save();

                $kept = array_filter([$profile->logo_path, $profile->logo_raster_path]);
                $obsolete = array_values(array_diff(array_unique($previous), $kept));

                DB::afterCommit(fn () => Storage::disk(self::DISK)->delete($obsolete));

                return $profile;
            });
        } catch (Throwable $e) {
            Storage::disk(self::DISK)->delete($written);

            throw $e;
        }
    }

    /**
     * @param  array{contents: string, extension: string}  $file
     * @param  list<string>  $written
     */
    private function store(array $file, array &$written): string
    {
        $path = 'business/'.Str::random(40).'.'.$file['extension'];

        Storage::disk(self::DISK)->put($path, $file['contents']);
        $written[] = $path;

        return $path;
    }
}
