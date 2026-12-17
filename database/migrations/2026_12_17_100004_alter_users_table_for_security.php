<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // NULL password = pending invitation (cannot log in yet).
            $table->string('password')->nullable()->change();

            $table->timestamp('deactivated_at')->nullable()->index()->after('remember_token');
            $table->timestamp('last_login_at')->nullable()->after('deactivated_at');

            $table->foreignId('created_by')->nullable()->after('last_login_at')
                ->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->after('created_by')
                ->constrained('users')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('updated_by');
            $table->dropConstrainedForeignId('created_by');
            $table->dropIndex(['deactivated_at']);
            $table->dropColumn(['deactivated_at', 'last_login_at']);
        });

        // Pending users have no password. An empty string never matches a
        // bcrypt/argon hash, so they still cannot log in after the rollback.
        DB::table('users')->whereNull('password')->update(['password' => '']);

        Schema::table('users', function (Blueprint $table) {
            $table->string('password')->nullable(false)->change();
        });
    }
};
