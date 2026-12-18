<?php

namespace App\Enums;

/**
 * State of a quote (docs/modulos/presupuestos.md 5.1). Pending = waiting for
 * the client's answer; final = a decision that does not change anymore.
 */
enum QuoteStatus: string
{
    case Draft = 'draft';
    case Sent = 'sent';
    case Accepted = 'accepted';
    case Rejected = 'rejected';
    case Expired = 'expired';
    case Superseded = 'superseded';

    public function label(): string
    {
        return __('quotes.statuses.'.$this->value);
    }

    /** Sent or expired: the client has not answered yet. */
    public function isPending(): bool
    {
        return $this === self::Sent || $this === self::Expired;
    }

    public function isFinal(): bool
    {
        return in_array($this, [self::Accepted, self::Rejected, self::Superseded], true);
    }

    /**
     * States a quote can move to from this one (the whole table of 5.1; the
     * draft that is discarded is deleted, not moved).
     *
     * @return list<self>
     */
    public function nextStatuses(): array
    {
        return match ($this) {
            self::Draft => [self::Sent],
            self::Sent => [self::Accepted, self::Rejected, self::Expired, self::Superseded],
            self::Expired => [self::Accepted, self::Rejected, self::Superseded],
            self::Accepted, self::Rejected, self::Superseded => [],
        };
    }

    public function canTransitionTo(self $to): bool
    {
        return in_array($to, $this->nextStatuses(), true);
    }

    /**
     * @param  list<self>  $statuses
     * @return list<string>
     */
    public static function valuesOf(array $statuses): array
    {
        return array_map(fn (self $status) => $status->value, $statuses);
    }

    /**
     * @return list<self>
     */
    public static function pending(): array
    {
        return [self::Sent, self::Expired];
    }
}
