<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Work orders, only the columns Step 4 uses (docs/modulos/ordenes-de-trabajo.md 2.2).
     * Delivery, warranty, reminders and appointment columns arrive with their own step.
     */
    public function up(): void
    {
        Schema::create('work_orders', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('number')->unique();

            $table->foreignId('client_id')->constrained('clients')->restrictOnDelete();
            $table->foreignId('device_id')->constrained('devices')->restrictOnDelete();
            $table->foreignId('technician_id')->nullable()->constrained('users')->nullOnDelete();

            // Fixed states as strings, mapped by PHP enums (WorkOrderStatus / WorkOrderOutcome).
            $table->string('status', 20)->default('received');
            $table->string('outcome', 20)->nullable();
            $table->timestamp('status_changed_at')->useCurrent();
            $table->timestamp('received_at')->useCurrent();

            $table->string('brought_by_name', 150)->nullable();
            $table->string('brought_by_phone', 30)->nullable();
            $table->text('problem_description');
            $table->json('reported_faults')->nullable(); // snapshot
            $table->json('intake_checklist')->nullable(); // snapshot
            $table->json('accessories')->nullable();
            $table->string('accessories_other', 255)->nullable();
            $table->text('physical_condition')->nullable();
            $table->boolean('data_backup_authorized')->default(false);

            // Both encrypted by the model cast (text: ciphertext is longer than the value).
            $table->text('device_password')->nullable();
            $table->string('device_password_type', 10)->nullable();
            $table->timestamp('device_password_erased_at')->nullable();

            $table->decimal('diagnosis_fee', 12, 2)->default(0);
            $table->string('diagnosis_fee_note', 255)->nullable();
            $table->text('diagnosis')->nullable();
            $table->timestamp('diagnosed_at')->nullable();
            $table->foreignId('diagnosed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->date('estimated_delivery_on')->nullable();
            $table->text('work_performed')->nullable();
            $table->timestamp('ready_at')->nullable();

            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('cancel_reason', 500)->nullable();

            $table->boolean('notify_client')->default(true);
            $table->text('pickup_code')->nullable(); // encrypted by the model cast

            // SHA-256 of the public token (lookup) and the token itself, encrypted, to reprint the QR.
            $table->char('public_token_hash', 64)->unique();
            $table->text('public_token');
            $table->timestamp('public_token_created_at')->useCurrent();

            $table->softDeletes();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'received_at']);
            $table->index(['technician_id', 'status']);
            $table->index(['client_id', 'received_at']);
            $table->index(['device_id', 'received_at']);
            $table->index(['status', 'ready_at']);
            $table->index(['status', 'estimated_delivery_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('work_orders');
    }
};
