<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Can be assigned as technician (work orders and appointments). An
            // attribute of the person, not a permission (docs/proyecto.md section 2.1).
            $table->boolean('is_technician')->default(false)->after('last_login_at');
            $table->index(['is_technician', 'deactivated_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['is_technician', 'deactivated_at']);
            $table->dropColumn('is_technician');
        });
    }
};
