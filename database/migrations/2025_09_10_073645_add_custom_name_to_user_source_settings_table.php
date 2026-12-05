<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::table('user_source_settings', function (Blueprint $table) {
            $table->string('custom_name', 255)->nullable()->after('status');
        });
    }

    public function down()
    {
        Schema::table('user_source_settings', function (Blueprint $table) {
            $table->dropColumn('custom_name');
        });
    }
};
