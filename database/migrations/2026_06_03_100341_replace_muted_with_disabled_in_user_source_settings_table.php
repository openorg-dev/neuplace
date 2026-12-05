<?php

use Illuminate\Database\Migrations\Migration;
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

        if ($isMysql) {
            // Add 'disabled' to the enum
            DB::statement("ALTER TABLE user_source_settings MODIFY COLUMN status ENUM('active', 'muted', 'disabled', 'pinned') DEFAULT 'active'");
        }

        // Migrate existing 'muted' records to 'disabled'
        DB::table('user_source_settings')->where('status', 'muted')->update(['status' => 'disabled']);

        if ($isMysql) {
            // Remove 'muted' from the enum
            DB::statement("ALTER TABLE user_source_settings MODIFY COLUMN status ENUM('active', 'disabled', 'pinned') DEFAULT 'active'");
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
            // Add 'muted' back to the enum
            DB::statement("ALTER TABLE user_source_settings MODIFY COLUMN status ENUM('active', 'muted', 'disabled', 'pinned') DEFAULT 'active'");
        }

        // Revert 'disabled' records back to 'muted'
        DB::table('user_source_settings')->where('status', 'disabled')->update(['status' => 'muted']);

        if ($isMysql) {
            // Remove 'disabled' from the enum
            DB::statement("ALTER TABLE user_source_settings MODIFY COLUMN status ENUM('active', 'muted', 'pinned') DEFAULT 'active'");
        }
    }
};
