<?php

use App\Http\Middleware\RequireManagementTwoFactor;
use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::view('dashboard', 'dashboard')
        ->middleware(RequireManagementTwoFactor::class)
        ->name('dashboard');
});

require __DIR__.'/settings.php';
