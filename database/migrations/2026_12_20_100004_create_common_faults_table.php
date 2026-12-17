<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations (docs/proyecto.md section 6).
     */
    public function up(): void
    {
        Schema::create('common_faults', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            // null: valid for every device type.
            $table->foreignId('device_type_id')->nullable()->constrained('device_types')->restrictOnDelete();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);

            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            // Active faults of a type plus the general ones, in order.
            $table->index(['is_active', 'device_type_id', 'sort_order'], 'common_faults_active_type_order_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('common_faults');
    }
};
