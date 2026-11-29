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
        foreach ($this->indexes() as [$tableName, $columns, $indexName]) {
            if (! Schema::hasIndex($tableName, $columns)) {
                Schema::table($tableName, function (Blueprint $table) use ($columns, $indexName): void {
                    $table->index($columns, $indexName);
                });
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        foreach ($this->indexes() as [$tableName, $columns, $indexName]) {
            if (Schema::hasIndex($tableName, $indexName)) {
                Schema::table($tableName, function (Blueprint $table) use ($indexName): void {
                    $table->dropIndex($indexName);
                });
            }
        }
    }

    /**
     * @return list<array{string, list<string>, string}>
     */
    private function indexes(): array
    {
        return [
            ['bill_items', ['bill_id'], 'bill_items_bill_id_index'],
            ['payments', ['bill_id'], 'payments_bill_id_index'],
            ['payments', ['paid_at'], 'payments_paid_at_index'],
            ['meter_readings', ['meter_id', 'reading_date'], 'meter_readings_meter_id_reading_date_index'],
            ['bills', ['customer_id'], 'bills_customer_id_index'],
            ['bills', ['billing_period_id'], 'bills_billing_period_id_index'],
            ['bills', ['meter_reading_id'], 'bills_meter_reading_id_index'],
            ['bills', ['current_reading_id'], 'bills_current_reading_id_index'],
            ['bills', ['previous_reading_id'], 'bills_previous_reading_id_index'],
            ['premises', ['customer_id'], 'premises_customer_id_index'],
            ['meters', ['premise_id'], 'meters_premise_id_index'],
            ['rate_tiers', ['rate_schedule_id'], 'rate_tiers_rate_schedule_id_index'],
        ];
    }
};
