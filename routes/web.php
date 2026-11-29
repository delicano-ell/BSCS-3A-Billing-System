<?php

use App\Http\Controllers\BillController;
use App\Http\Controllers\BillingPeriodController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\MeterController;
use App\Http\Controllers\MeterReadingController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return Inertia::render('welcome');
})->name('home');

Route::middleware(['auth'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');

    Route::resource('meter-readings', MeterReadingController::class)
        ->only(['index', 'create', 'store']);

    Route::resource('bills', BillController::class)
        ->only(['index', 'create', 'store', 'show']);

    Route::resource('billing-periods', BillingPeriodController::class)
        ->only(['index']);

    Route::resource('meters', MeterController::class)
        ->only(['create', 'store']);

    Route::resource('payments', PaymentController::class)
        ->only(['index', 'create', 'store']);

    Route::get('payments/{payment}/receipt', [PaymentController::class, 'receipt'])
        ->name('payments.receipt');

    Route::middleware('role:admin')->group(function () {
        Route::resource('users', UserController::class);

        Route::resource('billing-periods', BillingPeriodController::class)
            ->only(['create', 'store']);

        Route::resource('meter-readings', MeterReadingController::class)
            ->only(['edit', 'update', 'destroy']);

        Route::resource('meters', MeterController::class)
            ->only(['edit', 'update', 'destroy']);

        Route::resource('payments', PaymentController::class)
            ->only(['destroy']);
    });
});

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
