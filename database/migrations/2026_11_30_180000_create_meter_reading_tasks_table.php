<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('meter_reading_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('meter_id')->constrained('meters')->cascadeOnDelete();
            $table->date('reading_month');
            $table->foreignId('completed_reading_id')
                ->nullable()
                ->constrained('meter_readings')
                ->nullOnDelete();
            $table->timestamps();

            $table->unique(['meter_id', 'reading_month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('meter_reading_tasks');
    }
};
