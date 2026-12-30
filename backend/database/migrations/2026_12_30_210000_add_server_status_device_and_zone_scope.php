<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('test_sessions', function (Blueprint $table) {
            $table->uuid('device_id')->nullable()->after('geographic_zone_id');
            $table->foreign('device_id')->references('id')->on('devices')->nullOnDelete();
        });

        Schema::table('network_measurements', function (Blueprint $table) {
            $table->string('measurement_server_status', 20)->default('unknown')->after('server_response_quality');
            $table->string('measurement_server_status_source', 60)->nullable()->after('measurement_server_status');
        });
    }

    public function down(): void
    {
        Schema::table('network_measurements', function (Blueprint $table) {
            $table->dropColumn(['measurement_server_status', 'measurement_server_status_source']);
        });

        Schema::table('test_sessions', function (Blueprint $table) {
            $table->dropForeign(['device_id']);
            $table->dropColumn('device_id');
        });
    }
};
