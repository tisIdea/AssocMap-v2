<?php

// Connects public pages and protected staff actions to their handlers.

use App\Http\Controllers\AdminDashboardController;
use App\Http\Controllers\AdminSessionController;
use App\Http\Controllers\AssociationEstablishmentController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'public.landing')->name('home');
Route::view('/application', 'public.application')->name('public.application');
Route::view('/privacy-notice', 'public.policy', ['policy' => 'privacy'])->name('public.privacy');
Route::view('/terms-of-use', 'public.policy', ['policy' => 'terms'])->name('public.terms');

// Sign-in is available only to guests.
Route::middleware('guest:web')->group(function () {
    Route::get('/login', [AdminSessionController::class, 'create'])->name('login');
    Route::post('/login', [AdminSessionController::class, 'store'])
        ->middleware('throttle:5,1')->name('login.store');
});

Route::post('/logout', [AdminSessionController::class, 'destroy'])
    ->middleware('auth:web')->name('logout');

// Association administration requires an authenticated system administrator.
Route::middleware(['auth:web', 'system-admin'])->group(function () {
    Route::get('/admin', [AdminDashboardController::class, 'index'])->name('admin');
    Route::get('/admin/associations/create', [AssociationEstablishmentController::class, 'create'])->name('admin.associations.create');
    Route::get('/admin/associations/members-template', [AssociationEstablishmentController::class, 'template'])->name('admin.associations.template');
    Route::post('/admin/associations/preview', [AssociationEstablishmentController::class, 'preview'])->name('admin.associations.preview')->block(10, 10);
    Route::post('/admin/associations', [AssociationEstablishmentController::class, 'store'])->name('admin.associations.store')->block(10, 10);
    Route::get('/admin/associations/{association}/president', [AssociationEstablishmentController::class, 'editPresident'])->name('admin.associations.president.edit');
    Route::patch('/admin/associations/{association}/president', [AssociationEstablishmentController::class, 'updatePresident'])->name('admin.associations.president.update');
});
