<?php

namespace App\Models;

use App\Enums\ActivityLog;
use App\Models\Concerns\HasAuditColumns;
use App\Support\AppSettings;
use App\Support\BusinessClock;
use Database\Factories\QuoteFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Repair quote (docs/modulos/presupuestos.md 2). No soft deletes: only a draft
 * is deleted.
 *
 * Only the editable fields of a draft are mass assignable. status, number,
 * revision, kind, the amounts, the dates and the decision fields are set by the
 * actions (forceFill or explicit assignment). Amounts are decimal strings.
 *
 * kind, status, vat_mode and decision_channel are plain strings until the
 * backend step adds their enums (QuoteKind, QuoteStatus, VatMode,
 * QuoteDecisionChannel) and the casts.
 */
class Quote extends Model
{
    /** @use HasFactory<QuoteFactory> */
    use HasAuditColumns, HasFactory, LogsActivity;

    /** Statuses of a quote waiting for the client's answer. */
    private const PENDING = ['sent', 'expired'];

    /** @var list<string> */
    protected $fillable = ['vat_mode', 'vat_rate', 'notes_for_client'];

    /** @var list<string> */
    protected $hidden = ['snapshot', 'decision_ip'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'number' => 'integer',
            'revision' => 'integer',
            'vat_rate' => 'decimal:2',
            'subtotal' => 'decimal:2',
            'vat_amount' => 'decimal:2',
            'total' => 'decimal:2',
            'deduction_amount' => 'decimal:2',
            'amount_due' => 'decimal:2',
            'valid_until' => 'date',
            'estimated_delivery_on' => 'date',
            'sent_at' => 'datetime',
            'decided_at' => 'datetime',
            'accepted_late' => 'boolean',
            'snapshot' => 'array',
        ];
    }

    /**
     * "P-000045" or, from revision 2, "P-000045/2"; null while it has no number (draft that never went out).
     *
     * @return Attribute<string|null, never>
     */
    protected function code(): Attribute
    {
        return Attribute::get(function () {
            if ($this->number === null) {
                return null;
            }

            $code = (string) AppSettings::instance()->get('numbering.quote_prefix', 'P-')
                .str_pad((string) $this->number, 6, '0', STR_PAD_LEFT);

            return $this->revision > 1 ? $code.'/'.$this->revision : $code;
        });
    }

    /**
     * Label of the quote in the activity log screen.
     *
     * @return Attribute<string, never>
     */
    protected function name(): Attribute
    {
        return Attribute::get(fn () => $this->code ?? __('quotes.draft_label'));
    }

    /** @return BelongsTo<WorkOrder, $this> */
    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class)->withTrashed();
    }

    /** @return BelongsTo<self, $this> */
    public function previous(): BelongsTo
    {
        return $this->belongsTo(self::class, 'previous_quote_id');
    }

    /** @return BelongsTo<User, $this> */
    public function sentBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }

    /** @return BelongsTo<User, $this> */
    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /** @return HasMany<QuoteLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(QuoteLine::class)->orderBy('sort_order')->orderBy('id');
    }

    /** @return MorphMany<Document, $this> */
    public function documents(): MorphMany
    {
        return $this->morphMany(Document::class, 'documentable');
    }

    /**
     * Latest PDF of the quote: "regenerating" adds a row and the last one is the valid one.
     */
    public function latestDocument(): ?Document
    {
        return $this->documents()->where('type', 'quote')->latest('id')->first();
    }

    // ---------------------------------------------------------------------
    // Scopes
    // ---------------------------------------------------------------------

    /**
     * Waiting for the client: sent or expired.
     *
     * @param  Builder<self>  $query
     */
    public function scopePending(Builder $query): void
    {
        $query->whereIn('status', self::PENDING);
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeDrafts(Builder $query): void
    {
        $query->where('status', 'draft');
    }

    // ---------------------------------------------------------------------
    // State helpers
    // ---------------------------------------------------------------------

    public function isDraft(): bool
    {
        return $this->status === 'draft';
    }

    public function isPending(): bool
    {
        return in_array($this->status, self::PENDING, true);
    }

    /**
     * Expired by the daily command or, without waiting for it, sent and past
     * valid_until (valid through the end of that day, business time).
     */
    public function isEffectivelyExpired(?\DateTimeInterface $today = null): bool
    {
        if ($this->status === 'expired') {
            return true;
        }

        if ($this->status !== 'sent' || $this->valid_until === null) {
            return false;
        }

        $today ??= BusinessClock::today();

        return $this->valid_until->toDateString() < $today->format('Y-m-d');
    }

    public function getActivitylogOptions(): LogOptions
    {
        // Never the snapshot nor the IP of the public decision.
        return LogOptions::defaults()
            ->useLogName(ActivityLog::Workshop->value)
            ->logOnly([
                'work_order_id', 'number', 'revision', 'kind', 'status', 'vat_mode', 'vat_rate',
                'subtotal', 'vat_amount', 'total', 'deduction_amount', 'amount_due', 'valid_until',
                'estimated_delivery_on', 'notes_for_client', 'decision_channel', 'accepted_late', 'rejection_reason',
            ])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }
}
