<?php

namespace App\Console\Commands;

use App\Actions\Quotes\ExpireQuotes;
use Illuminate\Console\Command;

/**
 * Daily tasks of the workshop. Step 5 only expires quotes; Step 7 adds the
 * reminders and the abandonment of work orders.
 */
class WorkshopDaily extends Command
{
    protected $signature = 'workshop:daily';

    protected $description = 'Tareas diarias del taller: vence los presupuestos cuya validez terminó';

    public function handle(ExpireQuotes $expireQuotes): int
    {
        $expired = $expireQuotes->handle();

        $this->info("Presupuestos vencidos: {$expired}.");

        return self::SUCCESS;
    }
}
