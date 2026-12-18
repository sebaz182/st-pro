<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Repair quotes (docs/modulos/presupuestos.md 2.1). No soft deletes: only a
     * draft is deleted (physically) and the rest is kept as a record.
     */
    public function up(): void
    {
        Schema::create('quotes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('work_order_id')->constrained('work_orders')->restrictOnDelete();

            // Assigned when revision 1 is sent; revisions copy it. Null in a draft that never went out.
            $table->unsignedInteger('number')->nullable();
            $table->unsignedSmallInteger('revision')->default(1);
            $table->foreignId('previous_quote_id')->nullable()->constrained('quotes')->restrictOnDelete();

            // Fixed states as strings, mapped by PHP enums (QuoteKind, QuoteStatus, VatMode, QuoteDecisionChannel).
            $table->string('kind', 20);
            $table->string('status', 20)->default('draft');
            $table->string('vat_mode', 10);
            $table->decimal('vat_rate', 5, 2)->nullable();

            $table->decimal('subtotal', 12, 2)->default(0);
            $table->decimal('vat_amount', 12, 2)->default(0);
            $table->decimal('total', 12, 2)->default(0);
            $table->decimal('deduction_amount', 12, 2)->default(0);
            $table->decimal('amount_due', 12, 2)->default(0);

            $table->date('valid_until')->nullable();
            $table->date('estimated_delivery_on')->nullable();
            $table->text('notes_for_client')->nullable();

            $table->timestamp('sent_at')->nullable();
            $table->foreignId('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('decision_channel', 20)->nullable();
            $table->string('decision_ip', 45)->nullable();
            $table->boolean('accepted_late')->default(false);
            $table->string('rejection_reason', 500)->nullable();

            $table->json('snapshot')->nullable();

            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['number', 'revision']);
            $table->index(['work_order_id', 'id']);
            $table->index(['status', 'valid_until']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quotes');
    }
};
