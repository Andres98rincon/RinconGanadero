<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cattle_prices', function (Blueprint $table) {
            $table->id();
            $table->string('zone', 40);
            $table->string('category', 40);
            $table->date('recorded_on');
            $table->decimal('price_per_kg', 12, 2)->nullable();
            $table->decimal('price_per_head', 14, 2)->nullable();
            $table->string('source', 120)->nullable();
            $table->string('notes', 255)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();

            $table->unique(['zone', 'category', 'recorded_on']);
            $table->index(['zone', 'recorded_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cattle_prices');
    }
};
