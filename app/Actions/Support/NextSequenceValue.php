<?php

namespace App\Actions\Support;

use Illuminate\Support\Facades\DB;

/**
 * Next value of a gapless counter of the "sequences" table
 * (docs/modulos/ordenes-de-trabajo.md 2.1):
 *
 * 1. insertOrIgnore of the row, with last_value = start - 1, if it does not exist;
 * 2. SELECT ... FOR UPDATE on the row;
 * 3. last_value + 1, update and return.
 *
 * Call it inside the transaction that uses the value (CreateWorkOrder): the
 * row stays locked until the commit, so concurrent callers are serialized,
 * and a rollback also reverts the counter (no gaps).
 */
class NextSequenceValue
{
    /**
     * @param  int  $start  first number of a sequence that does not exist yet
     */
    public function handle(string $name, int $start = 1): int
    {
        return DB::transaction(function () use ($name, $start) {
            $now = now();

            DB::table('sequences')->insertOrIgnore([
                'name' => $name,
                'last_value' => max(0, $start - 1),
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $next = (int) DB::table('sequences')
                ->where('name', $name)
                ->lockForUpdate()
                ->value('last_value') + 1;

            DB::table('sequences')
                ->where('name', $name)
                ->update(['last_value' => $next, 'updated_at' => $now]);

            return $next;
        });
    }
}
