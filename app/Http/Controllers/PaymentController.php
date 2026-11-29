<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorePaymentRequest;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Services\PaymentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PaymentController extends Controller
{
    public function __construct(private readonly PaymentService $paymentService) {}

    public function index(Request $request): Response
    {
        $search = $this->searchTerm($request);

        $payments = Payment::query()
            ->with(['bill.customer', 'paymentMethod', 'receivedBy'])
            ->search($search)
            ->orderByDesc('paid_at')
            ->orderByDesc('id')
            ->paginate($this->paymentService->paymentsPerPage())
            ->withQueryString()
            ->through(fn (Payment $payment) => [
                'id' => $payment->id,
                'bill_id' => $payment->bill_id,
                'customer_name' => $payment->bill->customer->full_name,
                'payment_method' => $payment->paymentMethod->name,
                'amount' => Payment::formatMoney($payment->amount),
                'amount_tendered' => Payment::formatMoney($payment->amount_tendered),
                'change_amount' => Payment::formatMoney($payment->change_amount),
                'received_by' => $payment->receivedBy?->name ?? $payment->received_by_name ?? '—',
                'reference_no' => $payment->reference_no,
                'paid_at' => $payment->paid_at->format('Y-m-d H:i'),
            ]);

        return Inertia::render('payments/index', [
            'payments' => $payments,
            'search' => $search,
            'success' => session('success'),
        ]);
    }

    public function receipt(Request $request, Payment $payment): Response
    {
        return Inertia::render('payments/receipt', [
            'receipt' => $this->paymentService->receiptData($payment),
            'isDuplicate' => $this->paymentService->isDuplicateReceipt($payment, $request->boolean('reprint')),
            'success' => session('success'),
        ]);
    }

    public function create(): Response
    {
        $paymentMethods = PaymentMethod::query()
            ->orderBy('name')
            ->get(['id', 'name']);

        return Inertia::render('payments/create', [
            'bills' => $this->paymentService->payableBills(),
            'paymentMethods' => $paymentMethods,
        ]);
    }

    public function store(StorePaymentRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $payment = $this->paymentService->record($data['bill_id'], $data, $request->user());

        return redirect()->route('payments.receipt', $payment)
            ->with('success', 'Payment recorded. Change: '.Payment::formatMoney($payment->change_amount).'.');
    }

    public function destroy(Payment $payment): RedirectResponse
    {
        $this->paymentService->delete($payment);

        return redirect()->route('payments.index');
    }
}
