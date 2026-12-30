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
        $collisions = DB::select("
            SELECT geographic_zone_id, alert_type, rule_code, COUNT(*) AS active_count
            FROM alerts
            WHERE geographic_zone_id IS NOT NULL
              AND rule_code IS NOT NULL
              AND episode_state = 'active'
              AND ended_at IS NULL
            GROUP BY geographic_zone_id, alert_type, rule_code
            HAVING COUNT(*) > 1
            ORDER BY geographic_zone_id, alert_type, rule_code
        ");

        if ($collisions !== []) {
            $details = array_map(
                fn (object $row): string => sprintf(
                    'zone=%s type=%s regle=%s episodes_actifs=%d',
                    $row->geographic_zone_id,
                    $row->alert_type,
                    $row->rule_code,
                    $row->active_count,
                ),
                $collisions,
            );

            throw new \RuntimeException(
                'Rollback refusé : l\'ancien index unique interdirait plusieurs épisodes actifs dans une même zone. '
                .'Aucun épisode n\'a été modifié. Conflits : '.implode(' ; ', $details)
            );
        }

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
