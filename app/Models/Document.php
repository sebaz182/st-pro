<?php

namespace App\Models;

use App\Enums\DocumentKind;
use Database\Factories\DocumentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use LogicException;

/**
 * Generated document (PDF). Immutable: "regenerating" creates a new row and
 * the latest of each type is the valid one. The snapshot never holds the
 * device password nor the pickup code.
 */
class Document extends Model
{
    /** @use HasFactory<DocumentFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    /** @var list<string> */
    protected $fillable = ['documentable_type', 'documentable_id', 'type', 'path', 'sha256', 'size', 'snapshot', 'created_by'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['type' => DocumentKind::class, 'snapshot' => 'array', 'size' => 'integer'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Los documentos son inmutables.'));
        static::deleting(fn () => throw new LogicException('Los documentos son inmutables.'));
    }

    /** @return MorphTo<Model, $this> */
    public function documentable(): MorphTo
    {
        return $this->morphTo();
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
