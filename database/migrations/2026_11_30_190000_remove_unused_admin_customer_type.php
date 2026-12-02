<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('customer_types')
            ->whereRaw('LOWER(name) = ?', ['admin'])
            ->whereNotExists(fn ($query) => $query
                ->selectRaw('1')
                ->from('customers')
                ->whereColumn('customers.customer_type_id', 'customer_types.id'))
            ->whereNotExists(fn ($query) => $query
                ->selectRaw('1')
                ->from('rate_schedules')
                ->whereColumn('rate_schedules.customer_type', 'customer_types.name'))
            ->delete();
    }

    public function down(): void
    {
        //
    }
};
