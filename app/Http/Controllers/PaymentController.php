<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorePaymentRequest;
use App\Models\Payment;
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
        return Inertia::render('payments/index', $this->paymentService->list($request->query('search')) + [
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
        return Inertia::render('payments/create', [
            'bills' => $this->paymentService->payableBills(),
            'paymentMethods' => $this->paymentService->paymentMethods(),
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
