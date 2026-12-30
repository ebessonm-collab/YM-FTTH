<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('test_sessions', function (Blueprint $table) {
            $table->string('measurement_token_jti', 36)->nullable()->after('measurement_token_hash');
            $table->timestamp('started_at')->nullable()->after('expires_at');
            $table->timestamp('finished_at')->nullable()->after('started_at');
            $table->json('client_conditions')->nullable()->after('finished_at');
        });

        Schema::table('network_measurements', function (Blueprint $table) {
            $table->boolean('jitter_available')->default(false)->after('jitter_ms');
            $table->boolean('packet_loss_available')->default(false)->after('packet_loss_pct');
            $table->string('packet_loss_unavailable_reason', 80)->nullable()->after('packet_loss_available');
            $table->string('jitter_method', 80)->nullable()->after('jitter_available');
        });
    }

    public function down(): void
    {
        Schema::table('network_measurements', function (Blueprint $table) {
            $table->dropColumn([
                'jitter_available',
                'packet_loss_available',
                'packet_loss_unavailable_reason',
                'jitter_method',
            ]);
        });

        Schema::table('test_sessions', function (Blueprint $table) {
            $table->dropColumn([
                'measurement_token_jti',
                'started_at',
                'finished_at',
                'client_conditions',
            ]);
        });
    }
};
