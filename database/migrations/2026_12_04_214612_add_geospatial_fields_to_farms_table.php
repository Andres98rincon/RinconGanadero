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
        Schema::table('farms', function (Blueprint $table): void {
            $table->string('cadastral_code', 30)->nullable()->after('longitude')->index();
            $table->string('cadastral_previous_code', 30)->nullable()->after('cadastral_code');
            $table->string('property_registration_number', 40)->nullable()->after('cadastral_previous_code');
            $table->decimal('cadastral_area_m2', 14, 2)->nullable()->after('property_registration_number');
            $table->longText('boundary_geojson')->nullable()->after('cadastral_area_m2');
            $table->string('boundary_source', 20)->nullable()->after('boundary_geojson');
            $table->decimal('boundary_area_m2', 14, 2)->nullable()->after('boundary_source');
            $table->decimal('boundary_perimeter_m', 12, 2)->nullable()->after('boundary_area_m2');
            $table->timestamp('boundary_updated_at')->nullable()->after('boundary_perimeter_m');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('farms', function (Blueprint $table): void {
            $table->dropIndex(['cadastral_code']);
            $table->dropColumn([
                'cadastral_code', 'cadastral_previous_code', 'property_registration_number', 'cadastral_area_m2',
                'boundary_geojson', 'boundary_source', 'boundary_area_m2', 'boundary_perimeter_m', 'boundary_updated_at',
            ]);
        });
    }
};
