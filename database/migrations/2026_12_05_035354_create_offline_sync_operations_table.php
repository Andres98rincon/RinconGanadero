<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Bitácora de operaciones capturadas sin conexión. El UUID generado en el dispositivo es la
     * llave primaria, así un reenvío (respuesta perdida, dos pestañas, reintento) nunca se aplica dos veces.
     */
    public function up(): void
    {
        Schema::create('offline_sync_operations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('device_id', 64);
            $table->foreignId('farm_id')->nullable()->constrained()->nullOnDelete();
            $table->string('route_name', 80);
            $table->string('method', 8);
            $table->string('status', 16)->index();
            $table->unsignedSmallInteger('response_status')->nullable();
            $table->unsignedBigInteger('resource_id')->nullable();
            $table->string('message', 500)->nullable();
            $table->json('payload')->nullable();
            $table->json('server_values')->nullable();
            $table->timestamp('captured_at')->nullable();
            $table->string('resolution', 20)->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('offline_sync_operations');
    }
};
