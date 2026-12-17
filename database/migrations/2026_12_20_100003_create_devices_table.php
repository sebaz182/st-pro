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
        Schema::create('devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained('clients')->restrictOnDelete();
            $table->foreignId('device_type_id')->constrained('device_types')->restrictOnDelete();
            $table->foreignId('device_brand_id')->constrained('device_brands')->restrictOnDelete();
            $table->foreignId('device_model_id')->nullable()->constrained('device_models')->restrictOnDelete();

            $table->string('variant', 150)->nullable(); // free text: "128 GB, negro"
            $table->string('serial_number', 60)->nullable();
            // Derived on save (uppercase, no spaces, dashes, dots or slashes). NOT unique:
            // the same device may be registered twice and the system only warns.
            $table->string('serial_normalized', 60)->nullable()->index();
            $table->text('notes')->nullable();

            $table->softDeletes();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            // "Devices of a client" (the FK index on client_id is replaced by this one).
            $table->index(['client_id', 'deleted_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('devices');
    }
};
