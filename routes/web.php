<?php

use App\Http\Controllers\RentalController;
use App\Http\Controllers\StudioController;
use App\Http\Controllers\Web\FrontController;
use Illuminate\Support\Facades\Route;

Route::get('/', [FrontController::class, 'index'])->name('index');

Route::get('/category/{category:slug}', [FrontController::class, 'category'])->name('category');

Route::get('/brand/{brand:slug}/products', [FrontController::class, 'brand'])->name('brand');

Route::get('/details/{product:slug}', [FrontController::class, 'details'])->name('details');

Route::get('/booking/{product:slug}', [FrontController::class, 'booking'])->name('booking');

Route::post('/booking/{product:slug}/save', [FrontController::class, 'bookingSave'])->name('booking.save');

Route::get('/success-booking/{transaction}', [FrontController::class, 'successBooking'])->name('success.booking');

Route::post('/checkout/finish', [FrontController::class, 'checkoutStore'])->name('checkout.store');

Route::get('/checkout/{product:slug}/payment', [FrontController::class, 'checkout'])->name('checkout');

Route::get('/transactions', [FrontController::class, 'transactions'])->name('transactions');

Route::post('/transactions/details', [FrontController::class, 'transactionsDetails'])->middleware('throttle:6,1')->name('transactions.details');

Route::get('/t/{slug}', [RentalController::class, 'catalog']);
Route::middleware('throttle:30,1')->group(function () {
    Route::get('/r/{reference}/restore', [RentalController::class, 'restore'])->whereUuid('reference')->middleware('signed')->name('rentals.restore');
    Route::get('/t/{slug}/quote/{reference}', [RentalController::class, 'review'])->whereUuid('reference');
    Route::post('/t/{slug}/quote', [RentalController::class, 'quote']);
    Route::post('/t/{slug}/book/{reference}', [RentalController::class, 'book'])->whereUuid('reference');
    Route::match(['get', 'post'], '/r/{reference}', [RentalController::class, 'receipt'])->whereUuid('reference');
});
Route::get('/login', [StudioController::class, 'login'])->name('login');
Route::post('/login', [StudioController::class, 'login'])->middleware('throttle:5,1');
Route::middleware('auth')->prefix('studio')->controller(StudioController::class)->group(function () {
    Route::post('logout', 'logout');
    Route::get('/', 'index');
    Route::get('{id}', 'dashboard')->whereNumber('id');
    Route::get('{id}/report', 'report')->whereNumber('id');
    Route::post('{id}', 'manage')->whereNumber('id');
    Route::post('{id}/{reference}', 'change')->whereNumber('id')->whereUuid('reference');
    Route::get('{id}/{reference}/evidence/{item}/{stage}', 'evidence')->whereNumber('id')->whereNumber('item')->whereUuid('reference')->whereIn('stage', ['incoming', 'outgoing']);
    Route::get('{id}/{reference}/proof', 'proof')->whereNumber('id')->whereUuid('reference');
});
