<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Generated documents (PDF), immutable (docs/modulos/ordenes-de-trabajo.md 2.5).
     * Polymorphic: work orders now, quotes from Step 5.
     */
    public function up(): void
    {
        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $table->string('documentable_type', 50);
            $table->unsignedBigInteger('documentable_id');
            $table->string('type', 30);
            $table->string('path', 255);
            $table->char('sha256', 64);
            $table->unsignedInteger('size');
            $table->json('snapshot');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['documentable_type', 'documentable_id', 'type', 'id'], 'documents_documentable_type_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('documents');
    }
};
