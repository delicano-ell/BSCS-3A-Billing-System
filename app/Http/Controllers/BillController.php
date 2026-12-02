<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreBillRequest;
use App\Models\Bill;
use App\Services\BillService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class BillController extends Controller
{
    public function __construct(private readonly BillService $billService) {}

    public function index(Request $request): Response
    {
        return Inertia::render('bills/index', $this->billService->list($request->query('search')));
    }

    public function create(): Response
    {
        return Inertia::render('bills/create', $this->billService->createOptions());
    }

    public function store(StoreBillRequest $request): RedirectResponse
    {
        $bill = $this->billService->create($request->validated());

        return redirect()->route('bills.show', $bill);
    }

    public function show(Bill $bill): Response
    {
        return Inertia::render('bills/show', [
            'bill' => $this->billService->showData($bill),
        ]);
    }
}
