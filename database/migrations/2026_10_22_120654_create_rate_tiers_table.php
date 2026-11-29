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
        Schema::create('rate_tiers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rate_schedule_id')->constrained('rate_schedules');
            $table->decimal('min_kwh', 10,2);
            $table->decimal('max_kwh', 10,2)->nullable();
            $table->decimal('rate_per_kwh', 10, 4);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('rate_tiers');
    }
};
