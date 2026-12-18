<?php

namespace Database\Seeders;

use App\Models\Client;
use App\Models\Device;
use App\Models\Quote;
use App\Models\WorkOrder;
use App\Models\WorkOrderNote;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Test data for demos and manual QA (not part of DatabaseSeeder): a few
 * clients with devices and work orders in several states. It is additive and
 * only runs in local and testing; numbers continue after the last one used.
 *
 *     php artisan db:seed --class=DemoSeeder
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->command?->warn('DemoSeeder solo corre en los entornos local y testing; no se hizo nada.');

            return;
        }

        DB::transaction(function () {
            $next = ((int) WorkOrder::withTrashed()->max('number')) + 1;

            $states = ['received', 'inDiagnosis', 'awaitingApproval', 'inRepair', 'waitingParts', 'readyForPickup', 'delivered', 'cancelled'];

            foreach ($states as $state) {
                $client = Client::factory()->create();
                $device = Device::factory()->forClient($client)->create();

                $order = WorkOrder::factory()->forDevice($device)->{$state}()->create(['number' => $next++]);

                if ($state === 'inRepair') {
                    WorkOrderNote::factory()->create(['work_order_id' => $order->id]);
                    // Accepted quote of the work order in repair.
                    Quote::factory()->forWorkOrder($order)->accepted('counter')->itemized()->withLines()->create();
                }

                if ($state === 'awaitingApproval') {
                    // Quote waiting for the client's answer.
                    Quote::factory()->forWorkOrder($order)->sent()->included()->withLines()->create();
                }
            }

            // Expired quote (to accept it out of term in the manual QA).
            $expiredOrder = WorkOrder::factory()->awaitingApproval()->create(['number' => $next++]);
            Quote::factory()->forWorkOrder($expiredOrder)->expired()->included()->withLines()->create();

            WorkOrder::factory()->received()->overdue()->create(['number' => $next++, 'estimated_delivery_on' => now()->subDays(2)->toDateString()]);
        });

        // Keep the numbering in step with the demo rows.
        $max = (int) WorkOrder::withTrashed()->max('number');
        DB::table('sequences')->updateOrInsert(['name' => 'work_orders'], ['last_value' => $max, 'created_at' => now(), 'updated_at' => now()]);

        // Quote numbers: keep the sequence above the demo ones (never lower it).
        $maxQuote = (int) Quote::query()->max('number');
        $current = (int) DB::table('sequences')->where('name', 'quotes')->value('last_value');
        DB::table('sequences')->updateOrInsert(['name' => 'quotes'], ['last_value' => max($maxQuote, $current), 'created_at' => now(), 'updated_at' => now()]);
    }
}
