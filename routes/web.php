<?php

use App\Http\Controllers\BillController;
use App\Http\Controllers\BillingPeriodController;
use App\Http\Controllers\BillingSetupController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\MeterController;
use App\Http\Controllers\MeterReadingController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return Inertia::render('welcome', ['page' => 'home']);
})->name('home');

Route::get('/about', function () {
    return Inertia::render('welcome', ['page' => 'about']);
})->name('about');

Route::middleware(['auth'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');
    Route::get('meter-readings/export', [MeterReadingController::class, 'export'])
        ->name('meter-readings.export');

    Route::resource('meter-readings', MeterReadingController::class)
        ->only(['index', 'create', 'store']);

    Route::get('bills/export', [BillController::class, 'export'])
        ->name('bills.export');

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
        Route::resource('users', UserController::class)->except(['show']);
        Route::resource('billing-setup', BillingSetupController::class)
            ->only(['index', 'store']);
        Route::put('billing-setup/customer-types/{customerType}', [BillingSetupController::class, 'updateCustomerType'])
            ->name('billing-setup.customer-types.update');
        Route::delete('billing-setup/customer-types/{customerType}', [BillingSetupController::class, 'destroyCustomerType'])
            ->name('billing-setup.customer-types.destroy');
        Route::post('billing-setup/rates', [BillingSetupController::class, 'storeRateSchedule'])
            ->name('billing-setup.rates.store');
        Route::put('billing-setup/rates/{rateSchedule}', [BillingSetupController::class, 'updateRateSchedule'])
            ->name('billing-setup.rates.update');
        Route::delete('billing-setup/rates/{rateSchedule}', [BillingSetupController::class, 'destroyRateSchedule'])
            ->name('billing-setup.rates.destroy');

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
