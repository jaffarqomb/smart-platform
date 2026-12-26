<?php

use App\Http\Middleware\RequireManagementTwoFactor;
use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::view('dashboard', 'dashboard')
        ->middleware(RequireManagementTwoFactor::class)
        ->name('dashboard');
});

Route::middleware(['auth', 'verified', RequireManagementTwoFactor::class])->group(function () {
    Route::livewire('projects', 'pages::projects.index')->name('projects.index');
    Route::livewire('projects/create', 'pages::projects.create')->name('projects.create');
    Route::livewire('projects/{project}', 'pages::projects.show')->name('projects.show');
    Route::livewire('projects/{project}/tasks', 'pages::projects.tasks')->name('projects.tasks');
    Route::livewire('my-tasks', 'pages::tasks.mine')->name('tasks.mine');
});

require __DIR__.'/settings.php';
