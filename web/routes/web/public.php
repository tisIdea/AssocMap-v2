<?php

use App\Http\Controllers\AssociationDiscoveryController;
use App\Http\Controllers\MembershipTrackingController;
use App\Http\Controllers\ProjectPhotoController;
use App\Http\Controllers\ProjectSiteController;
use App\Http\Controllers\PublicMembershipApplicationController;
use App\Http\Middleware\DevelopmentPreview;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::view('/', 'public.landing')->name('home');
Route::get('/application', [AssociationDiscoveryController::class, 'municipalities'])->name('public.application');
Route::get('/application/municipalities', [AssociationDiscoveryController::class, 'chooseMunicipality'])->name('public.application.municipality.choose');
Route::get('/application/municipalities/{municipality}', [AssociationDiscoveryController::class, 'associations'])
    ->whereNumber('municipality')->name('public.application.associations');
Route::get('/application/municipalities/{municipality}/associations/{association}', [AssociationDiscoveryController::class, 'profile'])
    ->whereNumber(['municipality', 'association'])->name('public.application.profile');
Route::post('/application/municipalities/{municipality}/associations/{association}/apply', [AssociationDiscoveryController::class, 'start'])
    ->whereNumber(['municipality', 'association'])->name('public.application.start');
Route::get('/application/form', [AssociationDiscoveryController::class, 'form'])->name('public.application.form');
Route::get('/application/project-photos/{photo}', [ProjectPhotoController::class, 'show'])->whereNumber('photo')->name('public.application.photo');
Route::get('/application/preview', [AssociationDiscoveryController::class, 'preview'])->name('public.application.preview');
Route::post('/application', [PublicMembershipApplicationController::class, 'store'])->middleware('throttle:5,1')->name('public.application.store');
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

Route::view('/map', 'public-map')->name('public.map');
Route::get('/map/project-sites.geojson', [ProjectSiteController::class, 'publicGeoJson'])->name('public.project-sites');
Route::post('/associations/{association}/membership-applications', [PublicMembershipApplicationController::class, 'store'])
    ->whereNumber('association')->middleware('throttle:5,1,membership-application')->name('membership-applications.store');
