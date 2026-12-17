<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations. Single-row table (docs/proyecto.md 4.1): no
     * SoftDeletes, the row is never deleted.
     */
    public function up(): void
    {
        Schema::create('business_profile', function (Blueprint $table) {
            $table->id();

            // Identity and tax data.
            $table->string('name', 120)->unique();
            $table->string('legal_name', 150)->nullable();
            $table->string('tax_id', 13)->nullable();
            $table->string('tax_condition', 30)->nullable(); // App enum TaxCondition

            // Address.
            $table->string('street', 150)->nullable();
            $table->string('city', 100)->nullable();
            $table->string('province', 40)->nullable(); // App enum Province
            $table->string('postal_code', 10)->nullable();

            // Contact.
            $table->string('phone', 30)->nullable();
            $table->string('whatsapp', 20)->nullable(); // E.164
            $table->string('email', 255)->nullable();
            $table->string('website', 255)->nullable();
            $table->json('social_media')->nullable();
            $table->text('opening_hours_text')->nullable();

            // Brand and company theme (docs/proyecto.md 4.2.1).
            $table->string('logo_path', 255)->nullable();
            $table->string('logo_raster_path', 255)->nullable();
            $table->char('brand_color', 7)->nullable();
            $table->json('theme')->nullable();
            $table->boolean('theme_enabled')->default(false);

            // Regional.
            $table->string('timezone', 64)->default('America/Argentina/Buenos_Aires');
            $table->char('currency_code', 3)->default('ARS');
            $table->string('currency_symbol', 5)->default('$');

            $table->text('document_footer')->nullable();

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
        Schema::dropIfExists('business_profile');
    }
};
