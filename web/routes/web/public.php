<?php

use App\Http\Controllers\MembershipApplicationController;
use App\Http\Controllers\ProjectSiteController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'public.landing')->name('home');
Route::view('/application', 'public.application')->name('public.application');
Route::view('/privacy-notice', 'public.policy', ['policy' => 'privacy'])->name('public.privacy');
Route::view('/terms-of-use', 'public.policy', ['policy' => 'terms'])->name('public.terms');

Route::view('/map', 'public-map')->name('public.map');
Route::get('/map/project-sites.geojson', [ProjectSiteController::class, 'publicGeoJson'])->name('public.project-sites');
Route::post('/associations/{association}/membership-applications', [MembershipApplicationController::class, 'store'])
    ->whereNumber('association')->middleware('throttle:5,1,membership-application')->name('membership-applications.store');
