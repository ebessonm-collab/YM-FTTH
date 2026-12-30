<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('alert_events', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('alert_id');
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('event_type', 40);
            $table->string('from_status', 40)->nullable();
            $table->string('to_status', 40)->nullable();
            $table->json('payload')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->foreign('alert_id')->references('id')->on('alerts')->restrictOnDelete();
            $table->index(['alert_id', 'created_at']);
        });

        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION alert_events_append_only()
            RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'alert_events is append-only';
            END;
            $$ LANGUAGE plpgsql;
        SQL);

        DB::statement('
            CREATE TRIGGER alert_events_no_update_delete
            BEFORE UPDATE OR DELETE ON alert_events
            FOR EACH ROW EXECUTE FUNCTION alert_events_append_only()
        ');

        DB::statement('
            CREATE UNIQUE INDEX IF NOT EXISTS alert_observations_one_per_alert_instant
            ON alert_observations (alert_id, observed_at)
        ');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS alert_observations_one_per_alert_instant');
        DB::statement('DROP TRIGGER IF EXISTS alert_events_no_update_delete ON alert_events');
        DB::statement('DROP FUNCTION IF EXISTS alert_events_append_only()');
        Schema::dropIfExists('alert_events');
    }
};
