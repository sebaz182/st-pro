<?php

namespace App\Models;

use App\Enums\ActivityLog;
use App\Enums\Province;
use App\Enums\TaxCondition;
use App\Models\Concerns\HasAuditColumns;
use App\Support\AppUrl;
use Database\Factories\BusinessProfileFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * The business identity: a single row (docs/proyecto.md 4.1). Everything
 * reads it through BusinessProfile::current() (scoped binding: one query per
 * request or queued job, never shared between jobs of a worker).
 */
class BusinessProfile extends Model
{
    /** @use HasFactory<BusinessProfileFactory> */
    use HasAuditColumns, HasFactory, LogsActivity;

    public const DEFAULT_TIMEZONE = 'America/Argentina/Buenos_Aires';

    protected $table = 'business_profile';

    /**
     * Audit columns are never mass assignable. logo_path and logo_raster_path
     * are set with forceFill() after the file has been processed.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'legal_name',
        'tax_id',
        'tax_condition',
        'street',
        'city',
        'province',
        'postal_code',
        'phone',
        'whatsapp',
        'email',
        'website',
        'social_media',
        'opening_hours_text',
        'logo_path',
        'logo_raster_path',
        'brand_color',
        'theme',
        'theme_enabled',
        'timezone',
        'currency_code',
        'currency_symbol',
        'document_footer',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tax_condition' => TaxCondition::class,
            'province' => Province::class,
            'social_media' => 'array',
            'theme' => 'array',
            'theme_enabled' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        // Drop the memoized instance so the next read sees the saved data.
        static::saved(fn () => app()->forgetInstance(self::class));
    }

    /**
     * The only entry point to the business data. Without a saved row it
     * returns an unsaved instance with defaults; reading never writes.
     */
    public static function current(): self
    {
        return app(self::class);
    }

    /**
     * Resolver of the scoped container binding.
     */
    public static function resolveCurrent(): self
    {
        return self::query()->orderBy('id')->first() ?? self::withDefaults();
    }

    /**
     * The row, locked for update inside a transaction, or an unsaved one with
     * defaults when it does not exist yet (the first save creates it).
     */
    public static function lockedForUpdate(): self
    {
        return self::query()->orderBy('id')->lockForUpdate()->first() ?? self::withDefaults();
    }

    private static function withDefaults(): self
    {
        return new self([
            'name' => __('business.default_name'),
            'timezone' => self::DEFAULT_TIMEZONE,
            'currency_code' => 'ARS',
            'currency_symbol' => '$',
        ]);
    }

    public function isConfigured(): bool
    {
        return $this->exists;
    }

    /**
     * URL of the logo. Relative (for the web interface) unless $absolute:
     * mails and documents need an absolute URL built from APP_URL.
     */
    public function logoUrl(bool $absolute = false): ?string
    {
        return $this->fileUrl($this->logo_path, $absolute);
    }

    /**
     * URL of the PNG version of the logo (mails, PDF, favicon).
     */
    public function logoRasterUrl(bool $absolute = false): ?string
    {
        return $this->fileUrl($this->logo_raster_path, $absolute);
    }

    /**
     * Tax id with dashes: 20-12345678-3.
     */
    public function formattedTaxId(): ?string
    {
        if (! is_string($this->tax_id) || strlen($this->tax_id) !== 11) {
            return null;
        }

        return substr($this->tax_id, 0, 2).'-'.substr($this->tax_id, 2, 8).'-'.substr($this->tax_id, 10);
    }

    /**
     * Public URL of a stored logo file. The file name is random, so it is
     * also the cache version.
     */
    private function fileUrl(?string $path, bool $absolute): ?string
    {
        if (! $path) {
            return null;
        }

        return $absolute
            ? AppUrl::route('brand.logo', ['file' => basename($path)])
            : route('brand.logo', ['file' => basename($path)], false);
    }

    public function getActivitylogOptions(): LogOptions
    {
        // logo_path and logo_raster_path are storage paths, not binary data.
        return LogOptions::defaults()
            ->useLogName(ActivityLog::Settings->value)
            ->logOnly($this->fillable)
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }
}
