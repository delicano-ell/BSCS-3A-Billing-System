<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreBillRequest;
use App\Models\Bill;
use App\Models\BillingPeriod;
use App\Models\MeterReading;
use App\Services\BillService;
use App\Services\BillingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class BillController extends Controller
{
    public function index(Request $request, BillService $billService): Response
    {
        return Inertia::render('bills/index', $billService->list($request->query('search')));
    }

    public function create(): Response
    {
        $periods = BillingPeriod::query()
            ->orderByDesc('period_start')
            ->get()
            ->map(fn (BillingPeriod $period) => [
                'id' => $period->id,
                'period_start' => $period->period_start->toDateString(),
                'period_end' => $period->period_end->toDateString(),
                'label' => $period->period_start->toDateString().' — '.$period->period_end->toDateString(),
            ]);

        $readings = MeterReading::with('meter.premise.customer')
            ->whereDoesntHave('bills')
            ->orderByDesc('reading_date')
            ->orderByDesc('id')
            ->get()
            ->map(fn (MeterReading $reading) => [
                'id' => $reading->id,
                'reading_date' => $reading->reading_date->toDateString(),
                'label' => $reading->reading_date->toDateString().' — '.$reading->meter->meter_number.' — '.$reading->meter->premise->customer->full_name.' — '.$reading->consumption_kwh.' kWh',
            ]);

        return Inertia::render('bills/create', [
            'periods' => $periods,
            'readings' => $readings,
        ]);
    }

    public function store(StoreBillRequest $request, BillingService $billingService): RedirectResponse
    {
        $data = $request->validated();
        $reading = MeterReading::findOrFail($data['meter_reading_id']);
        $period = BillingPeriod::findOrFail($data['billing_period_id']);

        $bill = $billingService->generate($reading, $period);

        return redirect()->route('bills.show', $bill);
    }

    public function show(Bill $bill): Response
    {
        $bill->load([
            'customer',
            'premise',
            'billingPeriod',
            'rateSchedule.rateTiers',
            'billingStatus',
            'billItems',
            'payments.paymentMethod',
            'previousReading',
            'currentReading.meter',
        ]);

        $total = $bill->total();
        $paid = $bill->paid();
        $balance = $bill->balance();
        $status = $bill->status();

        return Inertia::render('bills/show', [
            'bill' => [
                'id' => $bill->id,
                'customer_name' => $bill->customer->full_name,
                'account_number' => $bill->customer->account_number,
                'premise_address' => implode(', ', array_filter([
                    $bill->premise->street,
                    $bill->premise->barangay,
                    $bill->premise->city,
                    $bill->premise->province,
                ])),
                'meter_number' => $bill->currentReading->meter->meter_number,
                'period_start' => $bill->billingPeriod->period_start->toDateString(),
                'period_end' => $bill->billingPeriod->period_end->toDateString(),
                'due_date' => $bill->billingPeriod->due_date->toDateString(),
                'issued_at' => $bill->issued_at?->format('Y-m-d H:i'),
                'previous_reading' => $bill->previous_reading_id === $bill->current_reading_id
                    ? $bill->currentReading->previous_reading
                    : $bill->previousReading->current_reading,
                'current_reading' => $bill->currentReading->current_reading,
                'consumption_kwh' => $bill->currentReading->consumption_kwh,
                'status' => $status,
                'is_disconnected' => $bill->isDisconnected(),
                'total' => number_format($total, 2, '.', ''),
                'paid' => number_format($paid, 2, '.', ''),
                'balance' => number_format($balance, 2, '.', ''),
                'items' => $bill->billItems->map(fn ($item) => [
                    'description' => $item->description,
                    'quantity' => $item->quantity,
                    'unit_price' => $item->unit_price,
                    'amount' => $item->amount,
                ]),
                'payments' => $bill->payments->map(fn ($payment) => [
                    'id' => $payment->id,
                    'payment_method' => $payment->paymentMethod->name,
                    'amount' => $payment->amount,
                    'reference_no' => $payment->reference_no,
                    'paid_at' => $payment->paid_at->format('Y-m-d H:i'),
                ]),
            ],
        ]);
    }
}
