<?php

namespace Database\Seeders;

use App\Models\Client;
use App\Models\Device;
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
                }
            }

            WorkOrder::factory()->received()->overdue()->create(['number' => $next++, 'estimated_delivery_on' => now()->subDays(2)->toDateString()]);
        });

        // Keep the numbering in step with the demo rows.
        $max = (int) WorkOrder::withTrashed()->max('number');
        DB::table('sequences')->updateOrInsert(['name' => 'work_orders'], ['last_value' => $max, 'created_at' => now(), 'updated_at' => now()]);
    }
}
