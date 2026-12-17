<?php

use App\Http\Controllers\AdminAreaController;
use App\Http\Controllers\AdminAssociationController;
use App\Http\Controllers\AdminDashboardController;
use App\Http\Controllers\AdminProjectController;
use App\Http\Controllers\ProjectPhotoController;
use App\Http\Controllers\AssociationEstablishmentController;
use App\Http\Controllers\AssociationMembershipController;
use App\Http\Controllers\FieldOfficerInvitationController;
use App\Http\Controllers\MembershipClaimController;
use App\Http\Controllers\ProductionCycleController;
use App\Http\Controllers\ProjectActivityController;
use App\Http\Controllers\ProjectIntakeController;
use App\Http\Controllers\ProjectMonitoringController;
use App\Http\Controllers\ProjectSiteController;
use Illuminate\Support\Facades\Route;

Route::middleware(['development-preview', 'auth:web', 'system-admin'])->group(function () {
    Route::get('/admin', [AdminDashboardController::class, 'index'])->name('admin');

    Route::get('/admin/field-officer-invitations', [FieldOfficerInvitationController::class, 'index'])->name('admin.invitations.index');
    Route::post('/admin/field-officer-invitations', [FieldOfficerInvitationController::class, 'store'])->middleware('throttle:10,1')->name('admin.invitations.store');
    Route::post('/admin/field-officer-invitations/{invitation}/resend', [FieldOfficerInvitationController::class, 'resend'])
        ->whereNumber('invitation')->middleware('throttle:10,1')->name('admin.invitations.resend');
    Route::delete('/admin/field-officer-invitations/{invitation}', [FieldOfficerInvitationController::class, 'revoke'])
        ->whereNumber('invitation')->name('admin.invitations.revoke');

    Route::get('/admin/membership-claims', [MembershipClaimController::class, 'index'])->name('admin.claims.index');
    Route::get('/admin/membership-claims/{claim}', [MembershipClaimController::class, 'review'])->whereNumber('claim')->name('admin.claims.review');
    Route::post('/admin/membership-claims/{claim}/approve', [MembershipClaimController::class, 'approve'])
        ->whereNumber('claim')->middleware('throttle:15,1')->name('admin.claims.approve');

    Route::get('/admin/areas', [AdminAreaController::class, 'index'])->name('admin.areas.index');
    Route::get('/admin/areas/barangays/create', [AdminAreaController::class, 'createBarangay'])->name('admin.areas.barangays.create');
    Route::post('/admin/areas/barangays', [AdminAreaController::class, 'storeBarangay'])->name('admin.areas.barangays.store');
    Route::get('/admin/areas/{municipality}', [AdminAreaController::class, 'show'])->whereNumber('municipality')->name('admin.areas.show');

    Route::get('/admin/associations', [AdminAssociationController::class, 'index'])->name('admin.associations.index');
    Route::get('/admin/associations/create', [AssociationEstablishmentController::class, 'create'])->name('admin.associations.create');
    Route::get('/admin/associations/members-template', [AssociationEstablishmentController::class, 'template'])->name('admin.associations.template');
    Route::post('/admin/associations/preview', [AssociationEstablishmentController::class, 'preview'])->name('admin.associations.preview')->block(10, 10);
    Route::post('/admin/associations/preview/correct', [AssociationEstablishmentController::class, 'correctDemographics'])->name('admin.associations.preview.correct')->block(10, 10);
    Route::post('/admin/associations', [AssociationEstablishmentController::class, 'store'])->name('admin.associations.store')->block(10, 10);
    Route::prefix('/admin/associations/{association}/members')->name('admin.associations.members.')
        ->where(['association' => '[0-9]+', 'membership' => '[0-9]+'])->group(function () {
            Route::get('/', [AssociationMembershipController::class, 'index'])->name('index');
            Route::get('/{membership}', [AssociationMembershipController::class, 'edit'])->name('edit');
            Route::patch('/{membership}', [AssociationMembershipController::class, 'update'])->name('update');
        });
    Route::get('/admin/associations/{association}/president', [AssociationEstablishmentController::class, 'editPresident'])->name('admin.associations.president.edit');
    Route::patch('/admin/associations/{association}/president', [AssociationEstablishmentController::class, 'updatePresident'])->name('admin.associations.president.update');
    Route::patch('/admin/associations/{association}/registration-reference', [AdminAssociationController::class, 'updateRegistrationReference'])
        ->whereNumber('association')->name('admin.associations.registration-reference.update');
    Route::get('/admin/associations/{association}/registration-reference/attachment', [AdminAssociationController::class, 'downloadRegistrationReference'])
        ->whereNumber('association')->name('admin.associations.registration-reference.download');
    Route::patch('/admin/associations/{association}/description', [AdminAssociationController::class, 'updateDescription'])->whereNumber('association')->name('admin.associations.description.update');
    Route::get('/admin/associations/{association}', [AdminAssociationController::class, 'show'])->whereNumber('association')->name('admin.associations.show');

    Route::get('/admin/projects', [AdminProjectController::class, 'index'])->name('admin.projects.index');
    Route::get('/admin/projects/create', [ProjectIntakeController::class, 'create'])->name('admin.projects.create');
    Route::post('/admin/projects', [ProjectIntakeController::class, 'store'])->name('admin.projects.store');
    Route::post('/admin/projects/approval-preview', [ProjectIntakeController::class, 'preview'])
        ->middleware('throttle:10,1')->name('admin.projects.approval.preview');
    Route::prefix('/admin/projects/{project}/photos')->where(['project' => '[0-9]+', 'photo' => '[0-9]+'])->name('admin.projects.photos.')->group(function () {
        Route::get('/', [ProjectPhotoController::class, 'index'])->name('index');
        Route::post('/', [ProjectPhotoController::class, 'store'])->name('store');
        Route::get('/{photo}', [ProjectPhotoController::class, 'preview'])->name('preview');
        Route::patch('/{photo}', [ProjectPhotoController::class, 'visibility'])->name('visibility');
    });
    Route::get('/admin/projects/{project}', [AdminProjectController::class, 'show'])->whereNumber('project')->name('admin.projects.show');
    Route::get('/admin/projects/{project}/sites', [ProjectSiteController::class, 'manage'])
        ->whereNumber('project')->name('admin.projects.sites');
    Route::get('/admin/projects/{project}/approval-document', [ProjectIntakeController::class, 'download'])
        ->whereNumber('project')->name('admin.projects.approval.download');
    Route::post('/admin/projects/{project}/harvests', [ProjectMonitoringController::class, 'storeHarvest'])
        ->whereNumber('project')->name('admin.projects.harvests.store');
    Route::post('/admin/projects/{project}/harvests/{harvest}/sales', [ProjectMonitoringController::class, 'storeSale'])
        ->whereNumber(['project', 'harvest'])->name('admin.projects.harvests.sales.store');

    Route::get('/admin/commodities/harvest-windows', [ProductionCycleController::class, 'windows'])->name('admin.commodities.harvest-windows');
    Route::put('/admin/commodities/{commodity}/harvest-window', [ProductionCycleController::class, 'configure'])
        ->whereNumber('commodity')->name('admin.commodities.harvest-window');
    Route::post('/admin/projects/{project}/close', [ProjectActivityController::class, 'close'])
        ->whereNumber('project')->name('admin.projects.close');
});
