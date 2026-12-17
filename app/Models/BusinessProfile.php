<?php

namespace App\Models;

use App\Enums\ActivityLog;
use App\Models\Concerns\HasAuditColumns;
use Database\Factories\BusinessProfileFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * The business identity: a single row (docs/proyecto.md 4.1).
 *
 * TODO(backend): cast tax_condition and province to the TaxCondition and
 * Province enums once they exist; until then they are plain strings.
 */
class BusinessProfile extends Model
{
    /** @use HasFactory<BusinessProfileFactory> */
    use HasAuditColumns, HasFactory, LogsActivity;

    protected $table = 'business_profile';

    /**
     * Audit columns are never mass assignable.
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
            'social_media' => 'array',
            'theme' => 'array',
            'theme_enabled' => 'boolean',
        ];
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
