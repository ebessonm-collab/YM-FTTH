<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('geographic_zones', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('code', 40)->unique();
            $table->string('name');
            $table->boolean('is_simulated')->default(true);
            $table->string('simulation_label')->default('donnee_synthetique_demonstration');
            $table->timestamps();
        });

        DB::statement('ALTER TABLE geographic_zones ADD COLUMN geom geometry(MultiPolygon, 4326)');
        DB::statement('CREATE INDEX geographic_zones_geom_gix ON geographic_zones USING GIST (geom)');
    }

    public function down(): void
    {
        Schema::dropIfExists('geographic_zones');
    }
};
