<?php

use App\Http\Controllers\MembershipApplicationController;
use App\Http\Controllers\ProjectSiteController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'public.landing')->name('home');

Route::view('/map', 'public-map')->name('public.map');
Route::get('/map/project-sites.geojson', [ProjectSiteController::class, 'publicGeoJson'])->name('public.project-sites');
Route::post('/associations/{association}/membership-applications', [MembershipApplicationController::class, 'store'])
    ->whereNumber('association')->middleware('throttle:5,1,membership-application')->name('membership-applications.store');
