<?php

namespace App\Models;

use App\Enums\ActivityLog;
use App\Enums\ClientType;
use App\Enums\DocumentType;
use App\Enums\TaxCondition;
use App\Models\Concerns\HasAuditColumns;
use App\Support\ClientNameNormalizer;
use Database\Factories\ClientFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Propaganistas\LaravelPhone\PhoneNumber;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;
use Throwable;

/**
 * Client of the workshop (docs/proyecto.md section 5). name_normalized,
 * mobile_e164 and the normalized document_number are derived on save.
 */
class Client extends Model
{
    /** @use HasFactory<ClientFactory> */
    use HasAuditColumns, HasFactory, LogsActivity, SoftDeletes;

    public const PHONE_COUNTRY = 'AR';

    /**
     * Derived columns and audit columns are never mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'type',
        'name',
        'document_type',
        'document_number',
        'tax_condition',
        'mobile_phone',
        'phone',
        'email',
        'address',
        'city',
        'notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => ClientType::class,
            'document_type' => DocumentType::class,
            'tax_condition' => TaxCondition::class,
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $client) {
            $client->name_normalized = ClientNameNormalizer::normalize($client->name);
            $client->mobile_e164 = self::toE164($client->mobile_phone);
            $client->tax_condition ??= TaxCondition::FinalConsumer;
            $client->document_number = self::normalizeDocumentNumber($client->document_number, $client->document_type);
        });
    }

    /**
     * E.164 of a mobile number (country AR by default), or null when it is blank or invalid.
     */
    public static function toE164(?string $number): ?string
    {
        if (blank($number)) {
            return null;
        }

        try {
            $phone = new PhoneNumber($number, self::PHONE_COUNTRY);

            if (! $phone->isValid()) {
                return null;
            }

            $e164 = $phone->formatE164();

            // Argentine mobiles carry the "9" after the country code (WhatsApp
            // format): "11 2345-6789" and "+54 9 11 2345-6789" are the same.
            return str_starts_with($e164, '+54') && ! str_starts_with($e164, '+549')
                ? '+549'.substr($e164, 3)
                : $e164;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Document as stored: digits only for DNI, CUIT and CUIL (and when the
     * type is unknown but the value is numeric); uppercase letters and digits
     * for passport and other.
     */
    public static function normalizeDocumentNumber(?string $value, ?DocumentType $type = null): ?string
    {
        if (blank($value)) {
            return null;
        }

        $clean = $type !== null && ! $type->isNumeric()
            ? strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $value))
            : (string) preg_replace('/\D/', '', $value);

        return $clean === '' ? null : $clean;
    }

    /**
     * Search by name (normalized), mobile (digits), document or email.
     *
     * @param  Builder<self>  $query
     */
    public function scopeSearch(Builder $query, string $term): void
    {
        $term = trim($term);

        if ($term === '') {
            return;
        }

        $like = fn (string $value) => '%'.addcslashes($value, '\\%_').'%';
        $name = ClientNameNormalizer::normalize($term);
        $digits = (string) preg_replace('/\D/', '', $term);

        $query->where(function (Builder $q) use ($term, $like, $name, $digits) {
            if ($name !== '') {
                $q->orWhere('name_normalized', 'like', $like($name));
            }

            if (strlen($digits) >= 3) {
                $q->orWhere('mobile_e164', 'like', $like($digits))
                    ->orWhere('document_number', 'like', $like($digits));
            }

            $q->orWhere('document_number', 'like', $like(strtoupper($term)))
                ->orWhere('email', 'like', $like($term));
        });
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeOfType(Builder $query, ClientType|string $type): void
    {
        $query->where('type', $type instanceof ClientType ? $type->value : $type);
    }

    /** @return HasMany<WorkOrder, $this> */
    public function workOrders(): HasMany
    {
        return $this->hasMany(WorkOrder::class);
    }

    /** @return HasMany<Device, $this> */
    public function devices(): HasMany
    {
        return $this->hasMany(Device::class);
    }

    /**
     * Open work orders of the client. Extension point of the delete warning
     * (docs 5: a client with open OTs can be removed, with a notice). Pending
     * for Step 4: it will count the open work orders when they exist.
     */
    public function openWorkOrdersCount(): int
    {
        return 0;
    }

    public function getActivitylogOptions(): LogOptions
    {
        // name_normalized and mobile_e164 are derived: logging them is noise.
        return LogOptions::defaults()
            ->useLogName(ActivityLog::Clients->value)
            ->logOnly($this->fillable)
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }
}
