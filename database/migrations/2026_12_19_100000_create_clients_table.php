<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations (docs/proyecto.md section 5).
     */
    public function up(): void
    {
        Schema::create('clients', function (Blueprint $table) {
            $table->id();

            // Identity. name_normalized is derived on save (lowercase, no accents).
            $table->string('type', 20)->default('individual')->index(); // App enum ClientType
            $table->string('name', 150);
            $table->string('name_normalized', 150)->index();

            // Document. document_number is stored normalized (digits for DNI/CUIT/CUIL).
            $table->string('document_type', 20)->nullable(); // App enum DocumentType
            $table->string('document_number', 20)->nullable()->index();
            $table->string('tax_condition', 30)->nullable(); // App enum TaxCondition

            // Contact. mobile_e164 is derived on save and feeds search and WhatsApp.
            $table->string('mobile_phone', 30)->nullable();
            $table->string('mobile_e164', 20)->nullable()->index();
            $table->string('phone', 30)->nullable();
            $table->string('email', 255)->nullable()->index();

            // Address.
            $table->string('address', 150)->nullable();
            $table->string('city', 100)->nullable();

            $table->text('notes')->nullable(); // Internal, validated to 2000 characters

            $table->softDeletes();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('clients');
    }
};
