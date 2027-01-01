<?php

use App\Http\Controllers\Admin;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\Customer;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\XenditWebhookController;
use App\Http\Middleware\EnsureCustomer;
use Illuminate\Support\Facades\Route;

// ---------- Halaman umum ----------
Route::get('/', [HomeController::class, 'index'])->name('home');

// ---------- Login & Daftar (hanya untuk yang belum login) ----------
Route::middleware('guest')->group(function () {
    Route::view('/lupa-password', 'auth.recover', ['token' => null])->name('password.request');
    Route::post('/lupa-password', [AuthController::class, 'forgot'])->middleware('throttle:5,1')->name('password.email');
    Route::get('/reset-password/{token}', fn (string $token) => view('auth.recover', compact('token')))->name('password.reset');
    Route::post('/reset-password', [AuthController::class, 'reset'])->middleware('throttle:5,1')->name('password.update');
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login']);
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:register');
});

Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

// /dashboard -> otomatis ke dashboard admin atau customer sesuai role
Route::get('/dashboard', function () {
    return redirect()->to(AuthController::homeFor(auth()->user()));
})->middleware('auth')->name('dashboard');

// ---------- Webhook Payment Gateway (Xendit) ----------
Route::post('/webhooks/xendit', [XenditWebhookController::class, 'handle'])
    ->middleware('throttle:xendit-webhook')
    ->name('webhooks.xendit');

// ---------- BOOKING (boleh tanpa login) ----------
Route::middleware(EnsureCustomer::class)
    ->prefix('customer')->name('customer.')
    ->group(function () {
        Route::get('/booking', [Customer\OrderController::class, 'create'])->name('orders.create');
        Route::post('/orders', [Customer\OrderController::class, 'store'])->middleware('throttle:booking')->name('orders.store');
        Route::get('/orders/{order}', [Customer\OrderController::class, 'show'])->name('orders.show');
        Route::get('/orders/{order}/invoice.pdf', [Customer\OrderController::class, 'invoice'])->name('orders.invoice');
        Route::get('/orders/{order}/pay', [Customer\OrderController::class, 'pay'])->name('orders.pay');
        Route::post('/orders/{order}/pay/xendit', [Customer\OrderController::class, 'payWithXendit'])->middleware('throttle:payment-init')->name('orders.pay-xendit');
        Route::patch('/orders/{order}/cancel', [Customer\OrderController::class, 'cancel'])->middleware('throttle:order-cancel')->name('orders.cancel');
    });

// ---------- Dashboard CUSTOMER ----------
Route::middleware(['auth', EnsureCustomer::class])
    ->prefix('customer')->name('customer.')
    ->group(function () {
        Route::get('/dashboard', [Customer\DashboardController::class, 'index'])->name('dashboard');

        Route::get('/orders', [Customer\OrderController::class, 'index'])->name('orders.index');

        Route::get('/profile', [Customer\ProfileController::class, 'edit'])->name('profile');
        Route::put('/profile', [Customer\ProfileController::class, 'update'])->name('profile.update');
    });

// ---------- PANEL TOKO (admin & staf) ----------
// Staf: dashboard, pesanan (transaksi harian), dan stok bahan.
// Admin: semua menu staf + laporan, layanan, kategori, data bahan, customer, dan akun pengguna.
Route::middleware(['auth', 'role:admin,staf'])
    ->prefix('admin')->name('admin.')
    ->group(function () {
        Route::get('/dashboard', [Admin\DashboardController::class, 'index'])->name('dashboard');

        Route::get('/orders', [Admin\OrderController::class, 'index'])->name('orders.index');
        Route::get('/orders/create', [Admin\OrderController::class, 'create'])->name('orders.create');
        Route::post('/orders', [Admin\OrderController::class, 'store'])->name('orders.store');
        Route::get('/orders/{order}', [Admin\OrderController::class, 'show'])->name('orders.show');
        Route::put('/orders/{order}', [Admin\OrderController::class, 'update'])->name('orders.update');
        Route::post('/orders/{order}/confirm', [Admin\OrderController::class, 'confirm'])->name('orders.confirm');
        Route::post('/orders/{order}/verify-payment', [Admin\OrderController::class, 'verifyPayment'])->name('orders.verify-payment');
        Route::post('/orders/{order}/notify', [Admin\OrderController::class, 'notify'])->name('orders.notify');

        // Stok bahan: staf melihat dan mencatat keluar-masuk, admin juga mengelola daftar bahannya (di bawah).
        Route::get('/materials', [Admin\MaterialController::class, 'index'])->name('materials.index');
        Route::get('/materials/{material}', [Admin\MaterialController::class, 'show'])->whereNumber('material')->name('materials.show');
        Route::post('/materials/{material}/stock', [Admin\MaterialController::class, 'adjust'])->name('materials.adjust');

        // ----- Khusus admin -----
        Route::middleware('role:admin')->group(function () {
            Route::post('/refunds/{id}', [Admin\RefundController::class, 'update'])->name('refunds.update');
            Route::post('/stock-requests/{id}', [Admin\MaterialController::class, 'review'])->name('stock.review');
            Route::get('/reports', [Admin\ReportController::class, 'index'])->name('reports.index');
            Route::get('/reports/csv', [Admin\ReportController::class, 'csv'])->name('reports.csv');
            Route::get('/reports/pdf', [Admin\ReportController::class, 'pdf'])->name('reports.pdf');

            Route::resource('services', Admin\ServiceController::class)->except('show');
            Route::resource('categories', Admin\CategoryController::class)->except('show');
            Route::resource('users', Admin\UserController::class)->except('show');
            Route::resource('materials', Admin\MaterialController::class)->except('index', 'show');

            Route::get('/customers', [Admin\CustomerController::class, 'index'])->name('customers.index');
        });
    });
