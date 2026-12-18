<?php

namespace App\Actions\Quotes;

use App\Enums\ActivityEvent;
use App\Enums\QuoteStatus;
use App\Models\Quote;
use App\Models\WorkOrder;
use App\Support\BusinessClock;
use Illuminate\Support\Facades\DB;

/**
 * Marks as expired the sent quotes whose validity ended before today (business
 * time), one by one with the locks in the usual order (work order, then quote)
 * and a "quote_expired" entry without causer. The work order stays in
 * awaiting_approval. Returns how many were marked. Decisions do not wait for
 * this: Quote::isEffectivelyExpired() covers the days the command did not run.
 */
class ExpireQuotes
{
    public function handle(): int
    {
        $today = BusinessClock::today()->toDateString();
        $count = 0;

        $candidates = Quote::query()
            ->where('status', QuoteStatus::Sent->value)
            ->where('valid_until', '<', $today)
            ->get(['id', 'work_order_id']);

        foreach ($candidates as $candidate) {
            $count += DB::transaction(function () use ($candidate, $today) {
                WorkOrder::query()->withTrashed()->lockForUpdate()->find($candidate->work_order_id);
                $quote = Quote::query()->lockForUpdate()->find($candidate->id);

                if ($quote === null || $quote->status !== QuoteStatus::Sent || $quote->valid_until === null || $quote->valid_until->toDateString() >= $today) {
                    return 0;
                }

                $quote->forceFill(['status' => QuoteStatus::Expired])->save();
                QuoteLog::record(ActivityEvent::QuoteExpired, $quote, null);

                return 1;
            });
        }

        return $count;
    }
}
