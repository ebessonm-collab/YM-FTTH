<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_profiles', function (Blueprint $table) {
            $table->decimal('declared_download_mbps', 8, 2)->nullable()->after('declared_subscriber_ref');
            $table->decimal('declared_upload_mbps', 8, 2)->nullable()->after('declared_download_mbps');
        });

        Schema::table('diagnosis_runs', function (Blueprint $table) {
            $table->string('diagnostic_status', 20)->default('inconclusive')->after('conclusion_code');
            $table->string('conclusion_label')->nullable()->after('diagnostic_status');
            $table->string('ruleset_version', 40)->nullable()->after('engine_version');
            $table->string('measurement_server_status', 20)->nullable()->after('ruleset_version');
            $table->json('limitations')->nullable()->after('disclaimer');
            $table->json('observed_values')->nullable()->after('limitations');
            $table->json('payload')->nullable()->after('observed_values');
            $table->unique('test_session_id');
        });

        Schema::create('diagnosis_settings', function (Blueprint $table) {
            $table->string('key', 80)->primary();
            $table->string('value', 40);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('diagnosis_settings');

        Schema::table('diagnosis_runs', function (Blueprint $table) {
            $table->dropUnique(['test_session_id']);
            $table->dropColumn([
                'diagnostic_status',
                'conclusion_label',
                'ruleset_version',
                'measurement_server_status',
                'limitations',
                'observed_values',
                'payload',
            ]);
        });

        Schema::table('user_profiles', function (Blueprint $table) {
            $table->dropColumn(['declared_download_mbps', 'declared_upload_mbps']);
        });
    }
};
