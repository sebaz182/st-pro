<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Status timeline of a work order (docs/modulos/ordenes-de-trabajo.md 2.3).
     * Immutable: no updated_at, no soft delete.
     */
    public function up(): void
    {
        Schema::create('work_order_status_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('work_order_id')->constrained('work_orders')->cascadeOnDelete();
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20);
            $table->string('outcome', 20)->nullable();
            $table->string('reason', 500)->nullable();
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete(); // null = system
            $table->timestamp('created_at')->useCurrent();

            $table->index(['work_order_id', 'id']);
            $table->index(['to_status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('work_order_status_changes');
    }
};
