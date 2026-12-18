<?php

namespace App\Models;

use App\Enums\QuoteLineKind;
use Database\Factories\QuoteLineFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Line of a quote. Part of the quote: no audit columns nor log of its own.
 * line_total is calculated by the server (QuoteCalculator), never mass assigned.
 */
class QuoteLine extends Model
{
    /** @use HasFactory<QuoteLineFactory> */
    use HasFactory;

    /** @var list<string> */
    protected $fillable = ['kind', 'description', 'quantity', 'unit_price', 'sort_order'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => QuoteLineKind::class,
            'quantity' => 'decimal:2',
            'unit_price' => 'decimal:2',
            'line_total' => 'decimal:2',
            'sort_order' => 'integer',
        ];
    }

    /** @return BelongsTo<Quote, $this> */
    public function quote(): BelongsTo
    {
        return $this->belongsTo(Quote::class);
    }
}
