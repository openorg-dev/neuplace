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
        $conn = Schema::getConnection();
        $isMysql = in_array($conn->getDriverName(), ['mysql', 'mariadb']);

        Schema::table('user_source_settings', function (Blueprint $table) {
            $table->boolean('is_pinned')->default(false)->after('status');
        });

        // Convert existing 'pinned' rows to 'active' + is_pinned = true
        DB::table('user_source_settings')->where('status', 'pinned')->update([
            'status' => 'active',
            'is_pinned' => true,
        ]);

        if ($isMysql) {
            // Alter the ENUM column to remove 'pinned' and add 'inactive'
            DB::statement("ALTER TABLE user_source_settings MODIFY COLUMN status ENUM('active', 'inactive', 'disabled') NULL");
        } else {
            // SQLite enforces the original ENUM as a CHECK constraint, so update it to match MySQL.
            Schema::table('user_source_settings', function (Blueprint $table) {
                $table->enum('status', ['active', 'inactive', 'disabled'])->nullable()->default('active')->change();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $conn = Schema::getConnection();
        $isMysql = in_array($conn->getDriverName(), ['mysql', 'mariadb']);

        if ($isMysql) {
            // Revert ENUM column
            DB::statement("ALTER TABLE user_source_settings MODIFY COLUMN status ENUM('active', 'disabled', 'pinned') NULL");
        }

        // We can optionally revert some 'active' + is_pinned=true back to 'pinned',
        // but it's lossy. We'll do a simple best-effort for rollback.
        DB::table('user_source_settings')->where('is_pinned', true)->update([
            'status' => 'pinned',
        ]);

        Schema::table('user_source_settings', function (Blueprint $table) {
            $table->dropColumn('is_pinned');
        });
    }
};
