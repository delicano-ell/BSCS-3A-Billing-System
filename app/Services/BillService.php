<?php

namespace App\Services;

use App\Models\Bill;
use App\Support\InputCleaner;
use Illuminate\Pagination\LengthAwarePaginator;

class BillService
{
    private const SEARCH_MAX_LENGTH = 100;

    /**
     * The paginated bill list for the Bills page.
     *
     * @param  mixed  $search  the raw "search" value from the URL; it is cleaned here
     * @return array{bills: LengthAwarePaginator, search: string}
     */
    public function list(mixed $search = null): array
    {
        $term = $this->cleanSearch($search);

        $bills = Bill::query()
            ->with(['customer', 'billingPeriod', 'billingStatus', 'billItems', 'payments'])
            ->search($term)
            ->orderByDesc('issued_at')
            ->orderByDesc('id')
            ->paginate((int) config('billing.bills_per_page'))
            ->withQueryString()
            ->through(fn (Bill $bill): array => $this->toListItem($bill));

        return [
            'bills' => $bills,
            'search' => $term,
        ];
    }

    /**
     * Same cleaning the other lists use: remove HTML and control characters, tidy spaces, limit the length.
     */
    private function cleanSearch(mixed $search): string
    {
        if (! is_string($search)) {
            return '';
        }

        return mb_substr(InputCleaner::text($search), 0, self::SEARCH_MAX_LENGTH);
    }

    /**
     * @return array{id: int, customer_name: string, period: string, due_date: string, total: string, paid: string, balance: string, status: string, is_disconnected: bool}
     */
    private function toListItem(Bill $bill): array
    {
        return [
            'id' => $bill->id,
            'customer_name' => $bill->customer->full_name,
            'period' => $bill->billingPeriod->period_start->toDateString().' — '.$bill->billingPeriod->period_end->toDateString(),
            'due_date' => $bill->billingPeriod->due_date->toDateString(),
            'total' => number_format($bill->total(), 2, '.', ''),
            'paid' => number_format($bill->paid(), 2, '.', ''),
            'balance' => number_format($bill->balance(), 2, '.', ''),
            'status' => $bill->status(),
            'is_disconnected' => $bill->isDisconnected(),
        ];
    }
}
