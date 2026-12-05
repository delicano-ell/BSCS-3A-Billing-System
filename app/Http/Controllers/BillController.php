<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreBillRequest;
use App\Models\Bill;
use App\Services\BillService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BillController extends Controller
{
    public function __construct(private readonly BillService $billService) {}

    public function index(Request $request): Response
    {
        return Inertia::render('bills/index', $this->billService->list(
            $request->query('search'),
            $request->query('status'),
        ));
    }

    public function export(Request $request): StreamedResponse
    {
        return response()->streamDownload(
            fn () => $this->billService->writeCsv(
                $request->query('search'),
                $request->query('status'),
            ),
            'bills.csv',
            ['Content-Type' => 'text/csv; charset=UTF-8'],
        );
    }

    public function create(Request $request): Response
    {
        return Inertia::render('bills/index', $this->billService->list(
            $request->query('search'),
            $request->query('status'),
        ) + [
            'createForm' => $this->billService->createOptions(),
            'showCreateDialog' => true,
        ]);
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
