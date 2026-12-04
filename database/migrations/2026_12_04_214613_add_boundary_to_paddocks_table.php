<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('paddocks', function (Blueprint $table): void {
            $table->string('color', 7)->nullable()->after('longitude');
            $table->longText('boundary_geojson')->nullable()->after('color');
            $table->decimal('boundary_area_m2', 14, 2)->nullable()->after('boundary_geojson');
            $table->boolean('boundary_outside_farm')->default(false)->after('boundary_area_m2');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('paddocks', function (Blueprint $table): void {
            $table->dropColumn(['color', 'boundary_geojson', 'boundary_area_m2', 'boundary_outside_farm']);
        });
    }
};
