<?php

namespace App\Support;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class BillBalanceQuery
{
    public static function build(): Builder
    {
        $itemTotals = DB::table('bill_items')
            ->selectRaw('bill_id, SUM(CAST(ROUND(amount * 100) AS INTEGER)) AS total_cents')
            ->groupBy('bill_id');
        $paymentTotals = DB::table('payments')
            ->selectRaw('bill_id, SUM(CAST(ROUND(amount * 100) AS INTEGER)) AS paid_cents')
            ->groupBy('bill_id');

        return DB::table('bills')
            ->join('billing_periods', 'billing_periods.id', '=', 'bills.billing_period_id')
            ->leftJoinSub($itemTotals, 'bi', 'bi.bill_id', '=', 'bills.id')
            ->leftJoinSub($paymentTotals, 'pm', 'pm.bill_id', '=', 'bills.id')
            ->selectRaw(
                'bills.id AS bill_id, bills.customer_id, bills.billing_period_id, billing_periods.due_date, COALESCE(bi.total_cents, 0) AS total_cents, COALESCE(pm.paid_cents, 0) AS paid_cents',
            );
    }
}
