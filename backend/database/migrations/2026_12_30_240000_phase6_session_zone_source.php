<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('test_sessions', function (Blueprint $table) {
            $table->string('zone_source', 20)->nullable()->after('geographic_zone_id');
        });

        DB::statement("
            ALTER TABLE test_sessions
            ADD CONSTRAINT test_sessions_zone_source_check
            CHECK (
                zone_source IS NULL
                OR zone_source IN ('profile', 'client', 'none')
            )
        ");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE test_sessions DROP CONSTRAINT IF EXISTS test_sessions_zone_source_check');

        Schema::table('test_sessions', function (Blueprint $table) {
            $table->dropColumn('zone_source');
        });
    }
};
