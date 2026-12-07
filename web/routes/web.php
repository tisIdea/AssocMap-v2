<?php

// Connects public pages and protected staff actions to their handlers.

use App\Http\Controllers\AdminDashboardController;
use App\Http\Controllers\AdminSessionController;
use App\Http\Controllers\AssociationEstablishmentController;
use App\Http\Controllers\MembershipApplicationController;
use App\Http\Controllers\MembershipTrackingController;
use App\Http\Middleware\DevelopmentPreview;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::view('/', 'public.landing')->name('home');
Route::view('/application', 'public.application')->name('public.application');
Route::get('/application/associations', [MembershipApplicationController::class, 'associations'])->name('public.application.associations');
Route::post('/application', [MembershipApplicationController::class, 'store'])->middleware('throttle:5,1')->name('public.application.store');
Route::get('/track-application', fn () => response()->view('public.application-tracking')->header('Cache-Control', 'no-store, private'))->name('public.application.tracking');
Route::post('/track-application', [MembershipTrackingController::class, 'lookup'])->middleware('throttle:5,1')->name('public.application.tracking.lookup');
Route::view('/privacy-notice', 'public.policy', ['policy' => 'privacy'])->name('public.privacy');
Route::view('/terms-of-use', 'public.policy', ['policy' => 'terms'])->name('public.terms');

Route::post('/_development/testing', function (Request $request) {
    abort_unless(DevelopmentPreview::available($request), 404);
    $data = $request->validate(['enabled' => ['required', 'boolean']]);
    $request->session()->put('development_preview', (bool) $data['enabled']);

    return response()->json(['enabled' => (bool) $data['enabled']])->header('Cache-Control', 'no-store');
})->name('development.testing');

// Sign-in is available only to guests.
Route::middleware('guest:web')->group(function () {
    Route::get('/login', [AdminSessionController::class, 'create'])->name('login');
    Route::post('/login', [AdminSessionController::class, 'store'])
        ->middleware('throttle:5,1')->name('login.store');
});

Route::post('/logout', [AdminSessionController::class, 'destroy'])
    ->middleware('auth:web')->name('logout');

// Association administration requires an authenticated system administrator.
Route::middleware(['development-preview', 'auth:web', 'system-admin'])->group(function () {
    Route::get('/admin', [AdminDashboardController::class, 'index'])->name('admin');
    Route::get('/admin/associations/create', [AssociationEstablishmentController::class, 'create'])->name('admin.associations.create');
    Route::get('/admin/associations/members-template', [AssociationEstablishmentController::class, 'template'])->name('admin.associations.template');
    Route::post('/admin/associations/preview', [AssociationEstablishmentController::class, 'preview'])->name('admin.associations.preview')->block(10, 10);
    Route::post('/admin/associations', [AssociationEstablishmentController::class, 'store'])->name('admin.associations.store')->block(10, 10);
    Route::get('/admin/associations/{association}/president', [AssociationEstablishmentController::class, 'editPresident'])->name('admin.associations.president.edit');
    Route::patch('/admin/associations/{association}/president', [AssociationEstablishmentController::class, 'updatePresident'])->name('admin.associations.president.update');
});
