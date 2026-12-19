<?php

use App\Http\Controllers\Admin\AccountController as AdminAccountController;
use App\Http\Controllers\Admin\AuthController as AdminAuthController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\NotificationController as AdminNotificationController;
use App\Http\Controllers\Admin\PaymentController as AdminPaymentController;
use App\Http\Controllers\Admin\PosController as AdminPosController;
use App\Http\Controllers\Admin\ResourceController as AdminResourceController;
use App\Http\Controllers\BookingController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\CustomerAccountController;
use App\Http\Controllers\CustomerAuthController;
use App\Http\Controllers\CustomerVerificationController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\PaymentController;
use App\Support\AdminResources;
use Illuminate\Support\Facades\Route;

Route::prefix('admin')->group(function (): void {
    Route::get('/login', [AdminAuthController::class, 'create'])->name('login');
    Route::post('/login', [AdminAuthController::class, 'store'])->middleware(['guest', 'throttle:5,1'])->name('admin.login.store');

    Route::middleware(['auth', 'admin'])->name('admin.')->group(function (): void {
        Route::get('/', AdminDashboardController::class)->name('dashboard');
        Route::post('/logout', [AdminAuthController::class, 'destroy'])->name('logout');
        Route::get('/account', [AdminAccountController::class, 'edit'])->name('account.edit');
        Route::put('/account', [AdminAccountController::class, 'update'])->name('account.update');
        Route::get('/pos', [AdminPosController::class, 'create'])->name('pos.create');
        Route::post('/pos', [AdminPosController::class, 'store'])->name('pos.store');
        Route::get('/pos/check-availability', [AdminPosController::class, 'availability'])->name('pos.availability');
        Route::get('/notifications', [AdminNotificationController::class, 'index'])->name('notifications.index');
        Route::post('/notifications/read-all', [AdminNotificationController::class, 'readAll'])->name('notifications.read-all');
        Route::post('/notifications/{notification}/read', [AdminNotificationController::class, 'read'])->name('notifications.read');
        Route::post('/orders/{order}/confirm-cash', [AdminPaymentController::class, 'confirmCash'])->name('orders.confirm-cash');
        Route::post('/orders/{order}/confirm-deposit', [AdminPaymentController::class, 'confirmDeposit'])->name('orders.confirm-deposit');
        Route::post('/orders/{order}/complete', [AdminPaymentController::class, 'complete'])->name('orders.complete');
        Route::post('/orders/{order}/cancel-booking', [AdminPaymentController::class, 'cancelBooking'])->name('orders.cancel-booking');
        Route::get('/bookings/check-availability', [AdminResourceController::class, 'bookingAvailability'])->name('bookings.availability');

        Route::get('/capsters/{barber}/detail', \App\Http\Controllers\Admin\CapsterDetailController::class)
            ->whereNumber('barber')->name('capsters.show');

        Route::get('/{resource}', [AdminResourceController::class, 'index'])->whereIn('resource', AdminResources::keys())->name('resources.index');
        Route::get('/{resource}/create', [AdminResourceController::class, 'create'])->whereIn('resource', AdminResources::keys())->name('resources.create');
        Route::post('/{resource}', [AdminResourceController::class, 'store'])->whereIn('resource', AdminResources::keys())->name('resources.store');
        Route::get('/{resource}/{record}/edit', [AdminResourceController::class, 'edit'])->whereIn('resource', AdminResources::keys())->whereNumber('record')->name('resources.edit');
        Route::put('/{resource}/{record}', [AdminResourceController::class, 'update'])->whereIn('resource', AdminResources::keys())->whereNumber('record')->name('resources.update');
        Route::delete('/{resource}/{record}', [AdminResourceController::class, 'destroy'])->whereIn('resource', AdminResources::keys())->whereNumber('record')->name('resources.destroy');
    });
});

Route::get('/', [PageController::class, 'home'])->name('home');
Route::get('/booking', [PageController::class, 'booking'])->name('booking');
Route::get('/shop', [PageController::class, 'shop'])->name('shop');
Route::get('/gallery', [PageController::class, 'gallery'])->name('gallery');

Route::prefix('pelanggan')->name('customer.')->group(function (): void {
    Route::get('/', [CustomerAuthController::class, 'access'])->name('access');
    Route::get('/masuk', [CustomerAuthController::class, 'createLogin'])->middleware('guest:customer')->name('login');
    Route::post('/masuk', [CustomerAuthController::class, 'storeLogin'])->middleware(['guest:customer', 'throttle:5,1'])->name('login.store');
    Route::get('/daftar', [CustomerAuthController::class, 'createRegister'])->middleware('guest:customer')->name('register');
    Route::post('/daftar', [CustomerAuthController::class, 'storeRegister'])->middleware(['guest:customer', 'throttle:5,1'])->name('register.store');
    Route::middleware('auth:customer')->group(function (): void {
        Route::get('/verifikasi', [CustomerVerificationController::class, 'show'])->name('verification.notice');
        Route::post('/verifikasi/{channel}/kirim', [CustomerVerificationController::class, 'send'])
            ->whereIn('channel', ['email', 'phone'])->middleware('throttle:6,1')->name('verification.send');
        Route::post('/verifikasi/{channel}', [CustomerVerificationController::class, 'verify'])
            ->whereIn('channel', ['email', 'phone'])->middleware('throttle:10,1')->name('verification.verify');
        Route::patch('/verifikasi/kontak', [CustomerVerificationController::class, 'updateContacts'])
            ->middleware('throttle:5,1')->name('verification.contacts');
        Route::get('/akun', [CustomerAccountController::class, 'show'])->middleware('customer.contacts.verified')->name('dashboard');
        Route::patch('/akun', [CustomerAccountController::class, 'update'])->middleware(['customer.contacts.verified', 'throttle:5,1'])->name('account.update');
        Route::post('/keluar', [CustomerAuthController::class, 'destroy'])->name('logout');
    });
});

Route::view('/about', 'about')->name('about');
Route::view('/contact', 'contact')->name('contact');

Route::post('/bookings', [BookingController::class, 'store'])->middleware(['throttle:10,1', 'customer.contacts.verified'])->name('bookings.store');
Route::get('/bookings/availability', [BookingController::class, 'availability'])->middleware('throttle:120,1')->name('bookings.availability');
Route::get('/bookings/minute-availability', [BookingController::class, 'minuteAvailability'])->middleware('throttle:60,1')->name('bookings.minute-availability');
Route::get('/bookings/unavailable-times', [BookingController::class, 'unavailableTimes'])->middleware('throttle:120,1')->name('bookings.unavailable-times');
Route::post('/orders', [OrderController::class, 'store'])->middleware(['throttle:10,1', 'customer.contacts.verified'])->name('orders.store');
Route::post('/contact', [ContactController::class, 'store'])->name('contact.store');
Route::get('/payments/{payment}', [PaymentController::class, 'show'])->name('payments.show');
Route::get('/payments/{payment}/invoice.pdf', [PaymentController::class, 'invoice'])->name('payments.invoice');
Route::get('/payments/{payment}/status', [PaymentController::class, 'status'])->middleware('throttle:120,1')->name('payments.status');
