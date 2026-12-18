<?php

namespace App\Models;

use App\Enums\ActivityLog;
use App\Enums\DevicePasswordType;
use App\Enums\DocumentKind;
use App\Enums\QuoteKind;
use App\Enums\QuoteStatus;
use App\Enums\WorkOrderOutcome;
use App\Enums\WorkOrderStatus;
use App\Models\Concerns\HasAuditColumns;
use App\Support\AppSettings;
use App\Support\BusinessClock;
use Database\Factories\WorkOrderFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Work order (docs/modulos/ordenes-de-trabajo.md 2.2). Has soft deletes but no
 * delete route: a work order with an error is cancelled, not deleted.
 *
 * status, outcome, diagnosis_fee, the technician, the diagnosis and closing
 * fields (diagnosis, estimated_delivery_on, work_performed, ready_at,
 * cancel_*) and the public token / pickup code are NOT mass assignable: only
 * the actions set them (forceFill or explicit assignment).
 */
class WorkOrder extends Model
{
    /** @use HasFactory<WorkOrderFactory> */
    use HasAuditColumns, HasFactory, LogsActivity, SoftDeletes;

    /** @var list<string> */
    protected $fillable = [
        'client_id',
        'device_id',
        'brought_by_name',
        'brought_by_phone',
        'problem_description',
        'reported_faults',
        'intake_checklist',
        'accessories',
        'accessories_other',
        'physical_condition',
        'data_backup_authorized',
        'device_password',
        'device_password_type',
        'diagnosis_fee_note',
        'notify_client',
    ];

    /** @var list<string> */
    protected $hidden = ['device_password', 'pickup_code', 'public_token', 'public_token_hash'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => WorkOrderStatus::class,
            'outcome' => WorkOrderOutcome::class,
            'device_password_type' => DevicePasswordType::class,
            'status_changed_at' => 'datetime',
            'received_at' => 'datetime',
            'reported_faults' => 'array',
            'intake_checklist' => 'array',
            'accessories' => 'array',
            'data_backup_authorized' => 'boolean',
            'device_password' => 'encrypted',
            'device_password_erased_at' => 'datetime',
            'diagnosis_fee' => 'decimal:2',
            'diagnosed_at' => 'datetime',
            'estimated_delivery_on' => 'date',
            'ready_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'notify_client' => 'boolean',
            'pickup_code' => 'encrypted',
            'public_token' => 'encrypted',
            'public_token_created_at' => 'datetime',
        ];
    }

    /**
     * Route key: the visible number (OT-000123 is shown, /ot/123 is routed).
     */
    public function getRouteKeyName(): string
    {
        return 'number';
    }

    /**
     * "OT-000123": configured prefix plus the number with 6 digits.
     *
     * @return Attribute<string, never>
     */
    protected function code(): Attribute
    {
        return Attribute::get(fn () => (string) AppSettings::instance()->get('numbering.work_order_prefix', 'OT-')
            .str_pad((string) $this->number, 6, '0', STR_PAD_LEFT));
    }

    /**
     * Label of the work order in the activity log screen ("OT-000123").
     *
     * @return Attribute<string, never>
     */
    protected function name(): Attribute
    {
        return Attribute::get(fn () => $this->code);
    }

    /** @return BelongsTo<Client, $this> */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class)->withTrashed();
    }

    /** @return BelongsTo<Device, $this> */
    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class)->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function technician(): BelongsTo
    {
        return $this->belongsTo(User::class, 'technician_id');
    }

    /** @return BelongsTo<User, $this> */
    public function diagnosedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diagnosed_by');
    }

    /** @return BelongsTo<User, $this> */
    public function cancelledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    /** @return HasMany<WorkOrderStatusChange, $this> */
    public function statusChanges(): HasMany
    {
        return $this->hasMany(WorkOrderStatusChange::class)->orderBy('id');
    }

    /** @return HasMany<WorkOrderNote, $this> */
    public function notes(): HasMany
    {
        return $this->hasMany(WorkOrderNote::class);
    }

    /** @return HasMany<Quote, $this> */
    public function quotes(): HasMany
    {
        return $this->hasMany(Quote::class)->orderBy('id');
    }

    /**
     * The quote waiting for the client's answer (sent or expired); at most one.
     *
     * @return HasOne<Quote, $this>
     */
    public function pendingQuote(): HasOne
    {
        return $this->hasOne(Quote::class)->ofMany(['id' => 'max'], fn (Builder $q) => $q->whereIn('status', QuoteStatus::valuesOf(QuoteStatus::pending())));
    }

    /**
     * The open draft; at most one.
     *
     * @return HasOne<Quote, $this>
     */
    public function draftQuote(): HasOne
    {
        return $this->hasOne(Quote::class)->ofMany(['id' => 'max'], fn (Builder $q) => $q->where('status', QuoteStatus::Draft->value));
    }

    /** @return HasMany<Quote, $this> */
    public function acceptedQuotes(): HasMany
    {
        return $this->hasMany(Quote::class)->where('status', QuoteStatus::Accepted->value)->orderBy('id');
    }

    /**
     * The quote a new revision can be made from: the pending one while the
     * work order is in awaiting_approval, or the last (rejected, initial) one
     * when the work order is ready for pickup because the client rejected it.
     */
    public function revisableQuote(): ?Quote
    {
        if ($this->status === WorkOrderStatus::AwaitingApproval) {
            return $this->quotes()->reorder()->whereIn('status', QuoteStatus::valuesOf(QuoteStatus::pending()))->latest('id')->first();
        }

        if ($this->status === WorkOrderStatus::ReadyForPickup && $this->outcome === WorkOrderOutcome::QuoteRejected) {
            $last = $this->quotes()->reorder()->where('status', '!=', QuoteStatus::Draft->value)->latest('id')->first();

            return $last?->status === QuoteStatus::Rejected && $last->kind === QuoteKind::Initial ? $last : null;
        }

        return null;
    }

    /** @return MorphMany<Document, $this> */
    public function documents(): MorphMany
    {
        return $this->morphMany(Document::class, 'documentable');
    }

    /**
     * Latest document of a kind: "regenerating" adds a row and the last one is the valid one.
     */
    public function latestDocument(DocumentKind $kind): ?Document
    {
        return $this->documents()->where('type', $kind->value)->latest('id')->first();
    }

    // ---------------------------------------------------------------------
    // Scopes
    // ---------------------------------------------------------------------

    /**
     * @param  Builder<self>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->whereIn('status', WorkOrderStatus::valuesOf(WorkOrderStatus::openCases()));
    }

    /**
     * Estimated date already past and the work order not ready yet.
     *
     * @param  Builder<self>  $query
     */
    public function scopeOverdue(Builder $query): void
    {
        $query->whereIn('status', WorkOrderStatus::valuesOf(WorkOrderStatus::overdueCandidates()))
            ->whereNotNull('estimated_delivery_on')
            ->where('estimated_delivery_on', '<', BusinessClock::today()->toDateString());
    }

    /**
     * Awaiting approval with the pending quote expired: marked by the daily
     * command or sent and past its valid_until (business time).
     *
     * @param  Builder<self>  $query
     */
    public function scopeWithExpiredQuote(Builder $query): void
    {
        $query->where('status', WorkOrderStatus::AwaitingApproval->value)
            ->whereHas('quotes', fn (Builder $q) => $q
                ->where(fn (Builder $e) => $e
                    ->where('status', QuoteStatus::Expired->value)
                    ->orWhere(fn (Builder $s) => $s
                        ->where('status', QuoteStatus::Sent->value)
                        ->where('valid_until', '<', BusinessClock::today()->toDateString()))));
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeForTechnician(Builder $query, User $technician): void
    {
        $query->where('technician_id', $technician->id);
    }

    /**
     * Search by number ("OT-000123", "ot123", "123"), client (name, mobile,
     * document, email) or device (serial or IMEI, brand, model).
     *
     * @param  Builder<self>  $query
     */
    public function scopeSearch(Builder $query, string $term): void
    {
        $term = trim($term);

        if ($term === '') {
            return;
        }

        $number = self::numberFromTerm($term);

        $query->where(function (Builder $q) use ($term, $number) {
            if ($number !== null) {
                $q->orWhere('number', $number);
            }

            $q->orWhereHas('client', fn (Builder $c) => $c->withTrashed()->search($term))
                ->orWhereHas('device', fn (Builder $d) => $d->withTrashed()->search($term));
        });
    }

    /**
     * The number a search term stands for: "OT-000123", "ot123" or "123"; null if it is not one.
     */
    public static function numberFromTerm(string $term): ?int
    {
        $prefix = preg_quote(rtrim((string) AppSettings::instance()->get('numbering.work_order_prefix', 'OT-'), '-'), '/');

        if (preg_match('/\A(?:(?:ot|'.$prefix.')[\s\-]*)?0*(\d{1,9})\z/i', trim($term), $match) !== 1) {
            return null;
        }

        return (int) $match[1] ?: null;
    }

    // ---------------------------------------------------------------------
    // State helpers
    // ---------------------------------------------------------------------

    public function isOpen(): bool
    {
        return $this->status?->isOpen() ?? false;
    }

    public function isFinal(): bool
    {
        return $this->status?->isFinal() ?? false;
    }

    /**
     * Intake data can be edited: open and the client still exists (a work
     * order of a deleted client is read only).
     */
    public function canBeEdited(): bool
    {
        return $this->isOpen() && ! $this->client?->trashed();
    }

    public function isOverdue(): bool
    {
        return $this->estimated_delivery_on !== null
            && in_array($this->status, WorkOrderStatus::overdueCandidates(), true)
            && $this->estimated_delivery_on->toDateString() < BusinessClock::today()->toDateString();
    }

    public function hasDevicePassword(): bool
    {
        return $this->device_password !== null;
    }

    /**
     * What the user can do now: permission AND state. The server checks both
     * again in each action.
     *
     * @return array<string, bool>
     */
    public function availableActions(User $user): array
    {
        $status = $this->status;
        $editable = $this->canBeEdited();
        $notReady = in_array($status, WorkOrderStatus::overdueCandidates(), true);
        $diagnosing = in_array($status, [WorkOrderStatus::InDiagnosis, WorkOrderStatus::InRepair, WorkOrderStatus::WaitingParts], true);
        $canQuote = $editable && $user->can('quote', $this);
        $draft = $this->draftQuote;

        return [
            'update' => $editable && $user->can('update', $this),
            'assign' => $editable && $user->can('assign', $this),
            'start_diagnosis' => $editable && $status === WorkOrderStatus::Received && $user->can('diagnose', $this),
            'save_diagnosis' => $editable && $diagnosing && $user->can('diagnose', $this),
            'estimated_delivery' => $editable && $notReady && $user->can('diagnose', $this),
            'pause' => $editable && $status === WorkOrderStatus::InRepair && $user->can('diagnose', $this),
            'resume' => $editable && $status === WorkOrderStatus::WaitingParts && $user->can('diagnose', $this),
            'mark_ready' => $editable && $diagnosing && $user->can('diagnose', $this),
            'withdraw' => $editable && in_array($status, [WorkOrderStatus::Received, WorkOrderStatus::InDiagnosis, WorkOrderStatus::AwaitingApproval], true) && $user->can('decide', $this),
            'cancel' => $editable && in_array($status, [WorkOrderStatus::Received, WorkOrderStatus::InDiagnosis], true) && $user->can('cancel', $this),
            'create_quote' => $canQuote && $draft === null && $status === WorkOrderStatus::InDiagnosis,
            'create_extension' => $canQuote && $draft === null && $status === WorkOrderStatus::InRepair,
            'edit_quote' => $canQuote && $draft !== null && in_array($status, $draft->draftOrderStates(), true),
            'discard_quote' => $canQuote && $draft !== null,
            'revise_quote' => $canQuote && $draft === null && $this->revisableQuote() !== null,
            'decide_quote' => $editable && $status === WorkOrderStatus::AwaitingApproval && $this->pendingQuote !== null && $user->can('decide', $this),
            'view_password' => $this->hasDevicePassword() && $user->can('viewPassword', $this),
            'history' => $user->can('history', $this),
            'add_note' => $user->can('update', $this),
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        // Never the password, the pickup code or the public token.
        return LogOptions::defaults()
            ->useLogName(ActivityLog::Workshop->value)
            ->logOnly([
                'number', 'client_id', 'device_id', 'technician_id', 'status', 'outcome',
                'brought_by_name', 'brought_by_phone', 'problem_description', 'reported_faults',
                'intake_checklist', 'accessories', 'accessories_other', 'physical_condition',
                'data_backup_authorized', 'device_password_type', 'diagnosis_fee', 'diagnosis_fee_note',
                'diagnosis', 'estimated_delivery_on', 'work_performed', 'cancel_reason', 'notify_client',
            ])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }
}
