<?php

use App\Http\Controllers\AdminLocaleController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return redirect('/admin');
})->name('home');

Route::post('/admin/locale', AdminLocaleController::class)
    ->middleware('throttle:60,1')
    ->name('admin.locale.switch');

Route::middleware(['auth'])->group(function () {
    Route::get('dashboard', function () {
        return Inertia::render('dashboard');
    })->name('dashboard');
});

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
