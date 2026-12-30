<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('DROP INDEX IF EXISTS alerts_one_active_episode_per_zone_rule');
        DB::statement("
            CREATE UNIQUE INDEX alerts_one_active_episode_per_zone_rule_nature
            ON alerts (geographic_zone_id, alert_type, rule_code, is_simulated)
            WHERE geographic_zone_id IS NOT NULL
              AND rule_code IS NOT NULL
              AND episode_state = 'active'
              AND ended_at IS NULL
        ");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS alerts_one_active_episode_per_zone_rule_nature');
        DB::statement("
            CREATE UNIQUE INDEX alerts_one_active_episode_per_zone_rule
            ON alerts (geographic_zone_id, alert_type, rule_code)
            WHERE geographic_zone_id IS NOT NULL
              AND rule_code IS NOT NULL
              AND episode_state = 'active'
              AND ended_at IS NULL
        ");
    }
};
