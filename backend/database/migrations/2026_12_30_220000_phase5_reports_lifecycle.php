<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_reports', function (Blueprint $table) {
            $table->uuid('diagnosis_run_id')->nullable()->after('test_session_id');
            $table->string('priority', 20)->default('normale')->after('status');
            $table->string('qualified_category', 50)->nullable()->after('category');
            $table->string('subscriber_status_label', 80)->nullable()->after('status');
            $table->string('zone_assignment', 20)->default('non_affecte')->after('geographic_zone_id');
            $table->json('diagnosis_snapshot')->nullable();
            $table->timestamp('qualified_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->unsignedTinyInteger('reopen_count')->default(0);
            $table->foreign('diagnosis_run_id')->references('id')->on('diagnosis_runs')->nullOnDelete();
            $table->index(['geographic_zone_id', 'status', 'created_at']);
            $table->index(['zone_assignment', 'status']);
        });

        DB::statement("
            UPDATE user_reports
            SET zone_assignment = CASE
                WHEN geographic_zone_id IS NULL THEN 'non_affecte'
                ELSE 'affecte'
            END
        ");

        DB::statement("
            ALTER TABLE user_reports
            ADD CONSTRAINT user_reports_zone_assignment_check
            CHECK (
                (zone_assignment = 'non_affecte' AND geographic_zone_id IS NULL)
                OR (zone_assignment = 'affecte' AND geographic_zone_id IS NOT NULL)
            )
        ");

        DB::statement("
            CREATE UNIQUE INDEX user_reports_one_open_per_session
            ON user_reports (user_id, test_session_id)
            WHERE test_session_id IS NOT NULL
              AND deleted_at IS NULL
              AND status IN (
                'nouveau',
                'en_attente_de_qualification',
                'en_cours_analyse',
                'en_investigation'
              )
        ");

        Schema::create('report_events', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('user_report_id');
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('event_type', 40);
            $table->string('from_status', 40)->nullable();
            $table->string('to_status', 40)->nullable();
            $table->json('payload')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->foreign('user_report_id')->references('id')->on('user_reports')->restrictOnDelete();
            $table->index(['user_report_id', 'created_at']);
        });

        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION report_events_append_only()
            RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'report_events is append-only';
            END;
            $$ LANGUAGE plpgsql;
        SQL);

        DB::statement('
            CREATE TRIGGER report_events_no_update_delete
            BEFORE UPDATE OR DELETE ON report_events
            FOR EACH ROW EXECUTE FUNCTION report_events_append_only()
        ');

        Schema::table('report_attachments', function (Blueprint $table) {
            $table->string('stored_name', 80)->nullable()->after('path');
            $table->string('detected_mime', 80)->nullable()->after('mime_type');
            $table->string('sha256', 64)->nullable()->after('size_bytes');
        });

        DB::statement('
            CREATE UNIQUE INDEX diagnosis_feedback_one_per_run_user
            ON diagnosis_feedback (diagnosis_run_id, user_id)
        ');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS diagnosis_feedback_one_per_run_user');
        Schema::table('report_attachments', function (Blueprint $table) {
            $table->dropColumn(['stored_name', 'detected_mime', 'sha256']);
        });
        DB::statement('DROP TRIGGER IF EXISTS report_events_no_update_delete ON report_events');
        DB::statement('DROP FUNCTION IF EXISTS report_events_append_only()');
        Schema::dropIfExists('report_events');
        DB::statement('DROP INDEX IF EXISTS user_reports_one_open_per_session');
        DB::statement('ALTER TABLE user_reports DROP CONSTRAINT IF EXISTS user_reports_zone_assignment_check');
        Schema::table('user_reports', function (Blueprint $table) {
            $table->dropForeign(['diagnosis_run_id']);
            $table->dropIndex(['geographic_zone_id', 'status', 'created_at']);
            $table->dropIndex(['zone_assignment', 'status']);
            $table->dropColumn([
                'diagnosis_run_id',
                'priority',
                'qualified_category',
                'subscriber_status_label',
                'zone_assignment',
                'diagnosis_snapshot',
                'qualified_at',
                'resolved_at',
                'closed_at',
                'reopen_count',
            ]);
        });
    }
};
