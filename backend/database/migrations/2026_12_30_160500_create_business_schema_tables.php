<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('test_servers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('base_url');
            $table->boolean('is_active')->default(true);
            $table->boolean('is_simulated')->default(false);
            $table->timestamps();
        });

        Schema::create('test_sessions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->uuid('test_server_id');
            $table->uuid('geographic_zone_id')->nullable();
            $table->string('status', 30)->default('created');
            $table->string('measurement_token_hash', 64)->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->boolean('is_simulated')->default(false);
            $table->timestamps();

            $table->foreign('test_server_id')->references('id')->on('test_servers')->restrictOnDelete();
            $table->foreign('geographic_zone_id')->references('id')->on('geographic_zones')->nullOnDelete();
            $table->index(['user_id', 'created_at']);
        });

        Schema::create('network_measurements', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('test_session_id');
            $table->decimal('download_mbps', 8, 2)->nullable();
            $table->decimal('upload_mbps', 8, 2)->nullable();
            $table->decimal('rtt_ms', 8, 2)->nullable();
            $table->decimal('jitter_ms', 8, 2)->nullable();
            $table->decimal('packet_loss_pct', 5, 2)->nullable();
            $table->string('server_response_quality', 30)->nullable();
            $table->string('source', 40)->default('prototype_measurement');
            $table->boolean('is_simulated')->default(false);
            $table->timestamps();

            $table->foreign('test_session_id')->references('id')->on('test_sessions')->cascadeOnDelete();
            $table->unique('test_session_id');
        });

        Schema::create('wifi_measurements', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('test_session_id');
            $table->boolean('available')->default(false);
            $table->integer('rssi_dbm')->nullable();
            $table->decimal('band_ghz', 3, 1)->nullable();
            $table->boolean('ssid_collected')->default(false);
            $table->boolean('is_simulated')->default(false);
            $table->timestamps();

            $table->foreign('test_session_id')->references('id')->on('test_sessions')->cascadeOnDelete();
            $table->unique('test_session_id');
        });

        Schema::create('diagnosis_runs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('test_session_id');
            $table->string('conclusion_code', 60);
            $table->decimal('confidence', 4, 3)->nullable();
            $table->string('engine_version', 30);
            $table->text('disclaimer');
            $table->timestamps();

            $table->foreign('test_session_id')->references('id')->on('test_sessions')->cascadeOnDelete();
        });

        Schema::create('diagnosis_findings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('diagnosis_run_id');
            $table->string('code', 60);
            $table->string('label');
            $table->decimal('confidence', 4, 3)->nullable();
            $table->json('evidence')->nullable();
            $table->timestamps();

            $table->foreign('diagnosis_run_id')->references('id')->on('diagnosis_runs')->cascadeOnDelete();
        });

        Schema::create('recommendations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('diagnosis_run_id');
            $table->string('code', 60);
            $table->text('body');
            $table->timestamps();

            $table->foreign('diagnosis_run_id')->references('id')->on('diagnosis_runs')->cascadeOnDelete();
        });

        Schema::create('diagnosis_feedback', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('diagnosis_run_id');
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('rating', 20);
            $table->text('comment')->nullable();
            $table->timestamps();

            $table->foreign('diagnosis_run_id')->references('id')->on('diagnosis_runs')->cascadeOnDelete();
        });

        Schema::create('user_reports', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->uuid('test_session_id')->nullable();
            $table->uuid('geographic_zone_id')->nullable();
            $table->string('category', 50);
            $table->text('description');
            $table->string('status', 40)->default('nouveau');
            $table->boolean('is_simulated')->default(false);
            $table->timestamps();
            $table->softDeletes();

            $table->foreign('test_session_id')->references('id')->on('test_sessions')->nullOnDelete();
            $table->foreign('geographic_zone_id')->references('id')->on('geographic_zones')->nullOnDelete();
            $table->index(['user_id', 'status']);
        });

        Schema::create('report_comments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('user_report_id');
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('body');
            $table->boolean('is_internal')->default(false);
            $table->timestamps();

            $table->foreign('user_report_id')->references('id')->on('user_reports')->cascadeOnDelete();
        });

        Schema::create('report_attachments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('user_report_id');
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('disk', 30)->default('local');
            $table->string('path');
            $table->string('original_name');
            $table->string('mime_type', 80)->nullable();
            $table->unsignedInteger('size_bytes')->nullable();
            $table->timestamps();

            $table->foreign('user_report_id')->references('id')->on('user_reports')->cascadeOnDelete();
        });

        Schema::create('alerts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('geographic_zone_id')->nullable();
            $table->string('alert_type', 50);
            $table->string('status', 30)->default('ouverte');
            $table->string('priority', 20)->default('normale');
            $table->decimal('confidence', 4, 3)->nullable();
            $table->unsignedInteger('distinct_subscribers')->default(0);
            $table->string('source', 40)->default('correlation');
            $table->boolean('is_simulated')->default(false);
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->foreign('geographic_zone_id')->references('id')->on('geographic_zones')->nullOnDelete();
        });

        Schema::create('alert_evidence', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('alert_id');
            $table->string('evidence_type', 40);
            $table->json('payload')->nullable();
            $table->timestamps();

            $table->foreign('alert_id')->references('id')->on('alerts')->cascadeOnDelete();
        });

        Schema::create('alert_comments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('alert_id');
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('body');
            $table->timestamps();

            $table->foreign('alert_id')->references('id')->on('alerts')->cascadeOnDelete();
        });

        Schema::create('incidents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('geographic_zone_id')->nullable();
            $table->string('title');
            $table->text('summary')->nullable();
            $table->string('status', 30)->default('ouvert');
            $table->string('origin', 30);
            $table->uuid('source_alert_id')->nullable();
            $table->boolean('is_published')->default(false);
            $table->timestamp('published_at')->nullable();
            $table->boolean('is_simulated')->default(false);
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->foreign('geographic_zone_id')->references('id')->on('geographic_zones')->nullOnDelete();
            $table->foreign('source_alert_id')->references('id')->on('alerts')->nullOnDelete();
            $table->unique('source_alert_id');
        });

        Schema::create('incident_alerts', function (Blueprint $table) {
            $table->uuid('incident_id');
            $table->uuid('alert_id');
            $table->primary(['incident_id', 'alert_id']);
            $table->foreign('incident_id')->references('id')->on('incidents')->cascadeOnDelete();
            $table->foreign('alert_id')->references('id')->on('alerts')->cascadeOnDelete();
            $table->unique('alert_id');
        });

        Schema::create('incident_reports', function (Blueprint $table) {
            $table->uuid('incident_id');
            $table->uuid('user_report_id');
            $table->primary(['incident_id', 'user_report_id']);
            $table->foreign('incident_id')->references('id')->on('incidents')->cascadeOnDelete();
            $table->foreign('user_report_id')->references('id')->on('user_reports')->cascadeOnDelete();
        });

        Schema::create('incident_events', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('incident_id');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('event_type', 40);
            $table->json('payload')->nullable();
            $table->timestamps();

            $table->foreign('incident_id')->references('id')->on('incidents')->cascadeOnDelete();
        });

        Schema::create('model_versions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('version', 30);
            $table->string('kind', 40);
            $table->json('metadata')->nullable();
            $table->timestamps();
        });

        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 50);
            $table->string('title');
            $table->text('body');
            $table->timestamp('read_at')->nullable();
            $table->json('payload')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'read_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('model_versions');
        Schema::dropIfExists('incident_events');
        Schema::dropIfExists('incident_reports');
        Schema::dropIfExists('incident_alerts');
        Schema::dropIfExists('incidents');
        Schema::dropIfExists('alert_comments');
        Schema::dropIfExists('alert_evidence');
        Schema::dropIfExists('alerts');
        Schema::dropIfExists('report_attachments');
        Schema::dropIfExists('report_comments');
        Schema::dropIfExists('user_reports');
        Schema::dropIfExists('diagnosis_feedback');
        Schema::dropIfExists('recommendations');
        Schema::dropIfExists('diagnosis_findings');
        Schema::dropIfExists('diagnosis_runs');
        Schema::dropIfExists('wifi_measurements');
        Schema::dropIfExists('network_measurements');
        Schema::dropIfExists('test_sessions');
        Schema::dropIfExists('test_servers');
    }
};
