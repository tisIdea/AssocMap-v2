<?php

use App\Http\Controllers\ApplicantActionController;
use App\Http\Controllers\AssociationDiscoveryController;
use App\Http\Controllers\MembershipEmailController;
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
    ->whereNumber('municipality')->name('public.application.profile');
Route::get('/associations/{association}/cover', [AssociationDiscoveryController::class, 'cover'])
    ->middleware('throttle:120,1,association-cover-read')->name('public.associations.cover');
Route::post('/application/municipalities/{municipality}/associations/{association}/apply', [AssociationDiscoveryController::class, 'start'])
    ->whereNumber('municipality')->name('public.application.start');
Route::get('/application/form', [AssociationDiscoveryController::class, 'form'])->name('public.application.form');
Route::get('/application/preview', [AssociationDiscoveryController::class, 'preview'])->name('public.application.preview');
Route::post('/application/email/send', [MembershipEmailController::class, 'send'])->block()->middleware('throttle:10,1,mailbox-send-application')->name('public.application.email.send');
Route::post('/application/email/verify', [MembershipEmailController::class, 'verify'])->block()->middleware('throttle:30,1,mailbox-verify-application')->name('public.application.email.verify');
Route::post('/application', [PublicMembershipApplicationController::class, 'store'])->block(60)->middleware('throttle:5,1')->name('public.application.store');
Route::prefix('application/manage')->name('applicant.')->group(function () {
    Route::get('/', [ApplicantActionController::class, 'show'])->name('show');
    Route::get('/recover', [ApplicantActionController::class, 'show'])->name('recover');
    foreach (['send', 'resend', 'confirm', 'act', 'correct', 'cancel'] as $method) {
        Route::post('/'.$method, [ApplicantActionController::class, $method])->block()->middleware('throttle:5,1,applicant-'.($method === 'resend' ? 'send' : $method))->name($method);
    }
});

Route::get('/track-application', fn () => response()->view('public.application-tracking')->header('Cache-Control', 'no-store, private'))->name('public.application.tracking');
Route::post('/track-application', [MembershipTrackingController::class, 'lookup'])->block()->middleware('throttle:5,1')->name('public.application.tracking.lookup');
Route::view('/privacy-notice', 'public.policy', ['policy' => 'privacy'])->name('public.privacy');
Route::view('/terms-of-use', 'public.policy', ['policy' => 'terms'])->name('public.terms');
Route::post('/_development/testing', function (Request $request) {
    abort_unless(DevelopmentPreview::available($request), 404);
    $data = $request->validate(['enabled' => ['required', 'boolean']]);
    $request->session()->put('development_preview', (bool) $data['enabled']);

    return response()->json(['enabled' => (bool) $data['enabled']])->header('Cache-Control', 'no-store');
})->name('development.testing');

Route::view('/map', 'public-map')->name('public.map');
Route::get('/map/project-sites.geojson', [ProjectSiteController::class, 'publicGeoJson'])
    ->middleware('throttle:60,1,public-project-sites')->name('public.project-sites');
Route::get('/map/associations/{association}', [AssociationDiscoveryController::class, 'mapDetails'])
    ->middleware('throttle:60,1,public-map-associations')->name('public.map.association');
Route::get('/map/associations/{association}/sites/{site}', [AssociationDiscoveryController::class, 'mapDetails'])
    ->middleware('throttle:60,1,public-map-associations')->name('public.map.site');
Route::get('/map/photos/{photo}', [ProjectPhotoController::class, 'publicImage'])
    ->middleware('throttle:60,1,public-map-photos')->name('public.map.photo');
Route::post('/associations/{association}/membership-applications', [PublicMembershipApplicationController::class, 'store'])
    ->block(60)->middleware('throttle:5,1,membership-application')->name('membership-applications.store');
