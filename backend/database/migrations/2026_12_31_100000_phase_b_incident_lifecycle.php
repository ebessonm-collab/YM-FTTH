<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('incident_comments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('incident_id');
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->text('body');
            $table->timestamps();

            $table->foreign('incident_id')->references('id')->on('incidents')->restrictOnDelete();
            $table->index(['incident_id', 'created_at']);
        });

        DB::statement('
            CREATE UNIQUE INDEX IF NOT EXISTS incident_reports_one_incident_per_report
            ON incident_reports (user_report_id)
        ');

        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION incident_events_append_only()
            RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'incident_events is append-only';
            END;
            $$ LANGUAGE plpgsql;
        SQL);

        DB::statement('
            CREATE TRIGGER incident_events_no_update_delete
            BEFORE UPDATE OR DELETE ON incident_events
            FOR EACH ROW EXECUTE FUNCTION incident_events_append_only()
        ');
    }

    public function down(): void
    {
        DB::statement('DROP TRIGGER IF EXISTS incident_events_no_update_delete ON incident_events');
        DB::statement('DROP FUNCTION IF EXISTS incident_events_append_only()');
        DB::statement('DROP INDEX IF EXISTS incident_reports_one_incident_per_report');
        Schema::dropIfExists('incident_comments');
    }
};
