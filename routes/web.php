<?php

use Illuminate\Support\Facades\Route;

// Root redirects to sales portal login or dashboard
Route::redirect('/', '/sales');

// The redirect logic for guests is now handled in bootstrap/app.php

// Admin Panel Locale Switcher (CSRF-protected, isolated to admin_locale session key)
Route::post('/admin/locale', [\App\Http\Controllers\Admin\LocaleController::class, 'switch'])
    ->name('admin.locale.switch');

// Admin Price Entries Snapshot Excel Export (auth:web + PriceEntryPolicy::canRestoreBackup)
Route::get('/admin/price-entries/backups/{backup}/export', [\App\Http\Controllers\Admin\PriceEntryBackupExportController::class, 'export'])
    ->middleware('auth:web')
    ->name('admin.price-entries.backups.export');

// Admin Vehicle Reservation Booking Form Download / Preview (auth:web + brand-scoped policy)
Route::get('/admin/reservations/{reservation}/booking-form', [\App\Http\Controllers\ReservationBookingFormController::class, 'showForAdmin'])
    ->middleware('auth:web')
    ->name('admin.reservations.booking-form');

Route::prefix('sales')->name('sales.')->group(function () {
    // Locale Switcher (accessible for both guest auth pages and authenticated portal)
    Route::post('/locale', [\App\Http\Controllers\Sales\LocaleController::class, 'switch'])->name('locale.switch');

    // Auth Routes
    Route::get('/login', [\App\Http\Controllers\Sales\AuthController::class, 'showLoginForm'])->name('login');
    Route::post('/login', [\App\Http\Controllers\Sales\AuthController::class, 'login'])
        ->middleware('throttle:30,1')
        ->name('login.post');
    Route::get('/register', \App\Livewire\Sales\Register::class)->name('register');
    Route::post('/logout', [\App\Http\Controllers\Sales\AuthController::class, 'logout'])->name('logout');

    // Authenticated Portal Routes (Protected by auth:sales + approval check)
    Route::middleware(['auth:sales', \App\Http\Middleware\EnsureSalesUserApproved::class])->group(function () {
        Route::get('/', [\App\Http\Controllers\Sales\PortalController::class, 'index'])->name('dashboard');
        Route::get('/offers', [\App\Http\Controllers\Sales\PortalController::class, 'offers'])->name('offers');
        Route::get('/cashback-calculator', \App\Livewire\Sales\CashbackCalculatorPage::class)->name('cashback-calculator');
        Route::get('/profile', \App\Livewire\Sales\Profile::class)->name('profile');
        Route::get('/reservations/{reservation}/booking-form', [\App\Http\Controllers\ReservationBookingFormController::class, 'showForSales'])
            ->name('reservations.booking-form');
        
        // Old step-by-step routes (kept for direct links/fallback)
        Route::get('/brand/{brand}', [\App\Http\Controllers\Sales\PortalController::class, 'showBrand'])->name('brand');
        Route::get('/brand/{brand}/model/{model_name}', [\App\Http\Controllers\Sales\PortalController::class, 'showModels'])->name('models');
        Route::get('/price/{car}', \App\Livewire\Sales\CarPriceDetail::class)->name('price');
        Route::get('/price-entry/{priceEntry}', \App\Livewire\Sales\CarPriceDetail::class)->name('price-entry');

        // Web Push Subscriptions (PWA / Mobile & Desktop background notifications)
        Route::post('/push-subscriptions', [\App\Http\Controllers\Sales\PushSubscriptionController::class, 'store'])
            ->name('push-subscriptions.store');
        Route::delete('/push-subscriptions', [\App\Http\Controllers\Sales\PushSubscriptionController::class, 'destroy'])
            ->name('push-subscriptions.destroy');
    });
});
