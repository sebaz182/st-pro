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
        Schema::create('device_models', function (Blueprint $table) {
            $table->id();
            $table->foreignId('device_brand_id')->constrained('device_brands')->restrictOnDelete();
            $table->foreignId('device_type_id')->constrained('device_types')->restrictOnDelete();
            $table->string('name', 150);
            $table->string('name_normalized', 150); // derived on save
            $table->boolean('is_active')->default(true);

            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            // Dedupe on the fly creation; its leading column also serves "models of a brand".
            $table->unique(['device_brand_id', 'device_type_id', 'name_normalized'], 'device_models_brand_type_name_unique');
            $table->index(['device_type_id', 'is_active']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('device_models');
    }
};
