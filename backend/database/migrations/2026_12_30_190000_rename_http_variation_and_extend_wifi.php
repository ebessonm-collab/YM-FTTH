<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('network_measurements', function (Blueprint $table) {
            $table->renameColumn('jitter_ms', 'http_response_time_variation_ms');
            $table->renameColumn('jitter_available', 'http_response_time_variation_available');
            $table->renameColumn('jitter_method', 'http_response_time_variation_method');
        });

        DB::table('network_measurements')
            ->where('http_response_time_variation_method', 'http_rtt_mean_absolute_consecutive_difference')
            ->update([
                'http_response_time_variation_method' => 'http_response_time_mean_absolute_consecutive_difference',
            ]);

        Schema::table('wifi_measurements', function (Blueprint $table) {
            $table->string('collection_status', 40)->default('not_collected')->after('available');
            $table->string('connection_state', 40)->nullable()->after('collection_status');
            $table->string('connection_state_status', 40)->default('not_collected')->after('connection_state');
            $table->string('connection_state_source', 60)->nullable()->after('connection_state_status');
            $table->string('rssi_status', 40)->default('not_collected')->after('rssi_dbm');
            $table->string('rssi_source', 60)->nullable()->after('rssi_status');
            $table->integer('link_speed_mbps')->nullable()->after('rssi_source');
            $table->string('link_speed_status', 40)->default('not_collected')->after('link_speed_mbps');
            $table->string('link_speed_source', 60)->nullable()->after('link_speed_status');
            $table->integer('frequency_mhz')->nullable()->after('link_speed_source');
            $table->string('frequency_status', 40)->default('not_collected')->after('frequency_mhz');
            $table->string('frequency_source', 60)->nullable()->after('frequency_status');
            $table->string('band_status', 40)->default('not_collected')->after('band_ghz');
            $table->string('band_source', 60)->nullable()->after('band_status');
            $table->boolean('bssid_collected')->default(false)->after('ssid_collected');
        });
    }

    public function down(): void
    {
        Schema::table('wifi_measurements', function (Blueprint $table) {
            $table->dropColumn([
                'collection_status',
                'connection_state',
                'connection_state_status',
                'connection_state_source',
                'rssi_status',
                'rssi_source',
                'link_speed_mbps',
                'link_speed_status',
                'link_speed_source',
                'frequency_mhz',
                'frequency_status',
                'frequency_source',
                'band_status',
                'band_source',
                'bssid_collected',
            ]);
        });

        DB::table('network_measurements')
            ->where('http_response_time_variation_method', 'http_response_time_mean_absolute_consecutive_difference')
            ->update([
                'http_response_time_variation_method' => 'http_rtt_mean_absolute_consecutive_difference',
            ]);

        Schema::table('network_measurements', function (Blueprint $table) {
            $table->renameColumn('http_response_time_variation_ms', 'jitter_ms');
            $table->renameColumn('http_response_time_variation_available', 'jitter_available');
            $table->renameColumn('http_response_time_variation_method', 'jitter_method');
        });
    }
};
