<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('alerts', function (Blueprint $table) {
            $table->string('rule_code', 60)->nullable()->after('alert_type');
            $table->string('config_version', 40)->nullable()->after('rule_code');
            $table->string('episode_state', 20)->default('active')->after('status');
            $table->string('observation_state', 20)->default('nouvelle')->after('episode_state');
            $table->timestamp('window_started_at')->nullable()->after('observation_state');
            $table->timestamp('last_observed_at')->nullable()->after('window_started_at');
            $table->timestamp('ended_at')->nullable()->after('last_observed_at');
            $table->string('simulation_label', 80)->nullable()->after('is_simulated');
        });

        Schema::create('alert_observations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('alert_id');
            $table->timestamp('observed_at');
            $table->unsignedInteger('distinct_subscribers')->default(0);
            $table->unsignedInteger('sample_size')->default(0);
            $table->decimal('abnormal_ratio', 5, 4)->nullable();
            $table->json('payload')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->foreign('alert_id')->references('id')->on('alerts')->restrictOnDelete();
            $table->index(['alert_id', 'observed_at']);
        });

        Schema::create('correlation_settings', function (Blueprint $table) {
            $table->string('key', 80)->primary();
            $table->string('value', 40);
            $table->timestamps();
        });

        DB::statement('CREATE INDEX IF NOT EXISTS test_sessions_zone_finished_at_index ON test_sessions (geographic_zone_id, finished_at)');
        DB::statement('CREATE INDEX IF NOT EXISTS alerts_zone_status_created_at_index ON alerts (geographic_zone_id, status, created_at)');
        DB::statement('CREATE INDEX IF NOT EXISTS alerts_episode_state_last_observed_at_index ON alerts (episode_state, last_observed_at)');
        DB::statement("
            CREATE UNIQUE INDEX alerts_one_active_episode_per_zone_rule
            ON alerts (geographic_zone_id, alert_type, rule_code)
            WHERE geographic_zone_id IS NOT NULL
              AND rule_code IS NOT NULL
              AND episode_state = 'active'
              AND ended_at IS NULL
        ");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS alerts_one_active_episode_per_zone_rule');
        DB::statement('DROP INDEX IF EXISTS alerts_episode_state_last_observed_at_index');
        DB::statement('DROP INDEX IF EXISTS alerts_zone_status_created_at_index');
        DB::statement('DROP INDEX IF EXISTS test_sessions_zone_finished_at_index');
        Schema::dropIfExists('correlation_settings');
        Schema::dropIfExists('alert_observations');
        Schema::table('alerts', function (Blueprint $table) {
            $table->dropColumn([
                'rule_code',
                'config_version',
                'episode_state',
                'observation_state',
                'window_started_at',
                'last_observed_at',
                'ended_at',
                'simulation_label',
            ]);
        });
    }
};
