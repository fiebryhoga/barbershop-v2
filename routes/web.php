<?php

use App\Http\Controllers\ProfileController;
use App\Http\Controllers\LandingPageController;
use App\Http\Controllers\BookingController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\AdminRefundController; // FIXED: Ditambahkan use statement
use Illuminate\Support\Facades\Route;

// Route buat tes aja tidak berpengaruh ke apa2
Route::get('/tes-rute-berhasil', function () {
    return '<h1>HALAMAN TES INI BERHASIL DIAKSES</h1>';
});

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
*/

Route::get('/', [LandingPageController::class, 'index'])->name('landing');
Route::get('/api/shop-hours', [BookingController::class, 'getShopHours']);
Route::post('/payment/callback', [PaymentController::class, 'handleCallback'])->name('payment.callback');

require __DIR__.'/auth.php';

Route::middleware(['auth', 'verified'])->group(function () {
    
    Route::get('/dashboard', function () {
        return redirect()->route('landing');
    })->name('dashboard');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');


    Route::get('booking/history', [BookingController::class, 'history'])->name('booking.history');
    Route::post('booking/{booking}/pay', [BookingController::class, 'pay'])->name('booking.pay');
        
    Route::resource('booking', BookingController::class)->except(['index']);

    Route::get('/payment/success/{booking}', [PaymentController::class, 'paymentSuccess'])->name('payment.success');

    Route::get('/booking/{booking}/refund', [BookingController::class, 'showRefundForm'])->name('booking.refund.form'); // FIXED: Konsisten pakai {booking}
    Route::post('/booking/{booking}/refund', [BookingController::class, 'submitRefund'])->name('booking.refund.submit'); // FIXED: Konsisten pakai {booking}

    Route::get('/booking/{booking}/status-json', [BookingController::class, 'getBookingStatusJson'])->name('booking.status.json');

    Route::prefix('admin')->name('admin.')->group(function () {
        Route::get('/refunds', [AdminRefundController::class, 'index'])->name('refunds.index');
        Route::post('/refunds/{refundRequest}/approve', [AdminRefundController::class, 'approve'])->name('refunds.approve');
        Route::post('/refunds/{refundRequest}/reject', [AdminRefundController::class, 'reject'])->name('refunds.reject');
    });
});