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
        Schema::create('weather_readings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('farm_id')->constrained()->cascadeOnDelete();
            $table->dateTime('observed_at');
            $table->decimal('temperature_c', 5, 2);
            $table->unsignedTinyInteger('relative_humidity')->nullable();
            $table->decimal('precipitation_mm', 6, 2)->nullable();
            $table->decimal('wind_speed_kmh', 5, 1)->nullable();
            $table->unsignedSmallInteger('weather_code')->nullable();
            $table->string('source', 20)->default('open-meteo');
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('notes', 500)->nullable();
            $table->timestamps();

            $table->unique(['farm_id', 'observed_at', 'source']);
            $table->index(['farm_id', 'observed_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('weather_readings');
    }
};
