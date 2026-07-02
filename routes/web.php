<?php

use App\Http\Controllers\ChargeController;
use App\Http\Controllers\LineController;
use App\Http\Controllers\MemberController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\StopController;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return Inertia::render('Welcome', [
        'canLogin' => Route::has('login'),
        'canRegister' => Route::has('register'),
        'laravelVersion' => Application::VERSION,
        'phpVersion' => PHP_VERSION,
    ]);
});

Route::middleware('auth')->group(function () {
    Route::get('/dashboard', fn() => inertia('Dashboard'))->name('dashboard');
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

Route::middleware(['auth', 'permission:members.create'])->group(function () {
    Route::post('/members', [MemberController::class, 'store'])->name('members.store');
    Route::post('/members/{member}/vehicles', [MemberController::class, 'addVehicle'])->name('members.vehicles.store');
});

Route::middleware(['auth', 'permission:members.view'])->group(function () {
    Route::get('/members', [MemberController::class, 'index'])->name('members.index');
    Route::get('/members/{member}', [MemberController::class, 'show'])->name('members.show');
});

Route::middleware(['auth', 'permission:members.edit'])->group(function () {
    Route::put('/members/{member}', [MemberController::class, 'update'])->name('members.update');
});

Route::middleware(['auth', 'permission:members.delete'])->group(function () {
    Route::delete('/members/{member}', [MemberController::class, 'destroy'])->name('members.destroy');
});

Route::middleware(['auth', 'permission:lines.view'])->group(function () {
    Route::get('/lines', [LineController::class, 'index'])->name('lines.index');
});

Route::middleware(['auth', 'permission:charges.view'])->group(function () {
    Route::get('/charges', [ChargeController::class, 'index'])->name('charges.index');
    Route::post('/charges', [ChargeController::class, 'store'])->name('charges.store');
    Route::put('/charges/{charge}', [ChargeController::class, 'update'])->name('charges.update');
});

Route::middleware(['auth', 'permission:stops.view'])->group(function () {
    Route::resource('stops', StopController::class)->only(['index', 'store', 'update']);
});

require __DIR__.'/auth.php';
