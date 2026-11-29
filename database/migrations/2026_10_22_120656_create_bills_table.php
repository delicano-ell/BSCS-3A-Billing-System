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
        Schema::create('bills', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained('customers');
            $table->foreignId('meter_reading_id')->constrained('meter_readings');
            $table->foreignId('premise_id')->constrained('premises');
            $table->foreignId('billing_period_id')->constrained('billing_periods');
            $table->foreignId('rate_schedule_id')->constrained('rate_schedules');
            $table->foreignId('previous_reading_id')->constrained('meter_readings');
            $table->foreignId('current_reading_id')->constrained('meter_readings');
            $table->foreignId('billing_status_id')->constrained('billing_statuses');
            $table->timestamp('issued_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('bills');
    }
};
