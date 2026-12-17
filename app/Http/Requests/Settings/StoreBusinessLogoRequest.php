<?php

namespace App\Http\Requests\Settings;

use App\Models\BusinessProfile;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

class StoreBusinessLogoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', BusinessProfile::class);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'logo' => [
                'required', 'file', 'mimes:png,jpg,jpeg,svg', 'mimetypes:image/png,image/jpeg,image/svg+xml', 'max:1024',
                $this->rasterDimensions(...),
            ],
            'logo_raster' => [
                'nullable', 'file', 'mimes:png', 'mimetypes:image/png', 'max:1024',
                $this->onlyWithSvgLogo(...),
                $this->rasterDimensions(...),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'logo.max' => __('business.validation.logo_max'),
            'logo.mimes' => __('business.validation.logo_type'),
            'logo.mimetypes' => __('business.validation.logo_type'),
            'logo_raster.max' => __('business.validation.logo_max'),
            'logo_raster.mimes' => __('business.validation.logo_type'),
            'logo_raster.mimetypes' => __('business.validation.logo_type'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return __('business.attributes');
    }

    private function isSvg(?UploadedFile $file): bool
    {
        return $file !== null && $file->isValid() && $file->getMimeType() === 'image/svg+xml';
    }

    private function rasterDimensions(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $value instanceof UploadedFile || ! $value->isValid() || $this->isSvg($value)) {
            return;
        }

        $size = @getimagesize($value->getRealPath());

        if ($size === false) {
            return; // not decodable: LogoProcessor rejects it
        }

        if (min($size[0], $size[1]) < 64 || max($size[0], $size[1]) > 4000) {
            $fail(__('business.validation.logo_dimensions'));
        }
    }

    private function onlyWithSvgLogo(string $attribute, mixed $value, Closure $fail): void
    {
        $logo = $this->file('logo');

        if (! $this->isSvg($logo instanceof UploadedFile ? $logo : null)) {
            $fail(__('business.validation.logo_raster_without_svg'));
        }
    }
}
