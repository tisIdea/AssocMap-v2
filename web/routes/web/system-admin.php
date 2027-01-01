<?php

use App\Http\Controllers\AccountRecoveryController;
use App\Http\Controllers\AdminAreaController;
use App\Http\Controllers\AdminAssociationController;
use App\Http\Controllers\AdminDashboardController;
use App\Http\Controllers\AdminProjectController;
use App\Http\Controllers\AssociationDescriptionController;
use App\Http\Controllers\AssociationEstablishmentController;
use App\Http\Controllers\AssociationMembershipController;
use App\Http\Controllers\FieldOfficerInvitationController;
use App\Http\Controllers\MembershipApplicationController;
use App\Http\Controllers\MembershipClaimController;
use App\Http\Controllers\ProductionCycleController;
use App\Http\Controllers\ProjectActivityController;
use App\Http\Controllers\ProjectIntakeController;
use App\Http\Controllers\ProjectPhotoController;
use App\Http\Controllers\ProjectSiteController;
use App\Http\Controllers\SystemUserStatusController;
use App\Models\AccountRole;
use Illuminate\Support\Facades\Route;

Route::middleware(['development-preview', 'auth:web', 'role:'.AccountRole::Admin->value])->group(function () {
    Route::get('/admin', [AdminDashboardController::class, 'index'])->name('admin');
    Route::get('/admin/navigation-badges', [AdminDashboardController::class, 'navigationBadges'])
        ->middleware('throttle:60,1,admin-navigation')->name('admin.navigation-badges');

    Route::patch('/admin/users/{account}/status', SystemUserStatusController::class)
        ->whereUuid('account')->middleware('throttle:30,1')->name('admin.users.status');
    Route::patch('/admin/users/{account}/assignments', [SystemUserStatusController::class, 'reassign'])
        ->whereUuid('account')->middleware('throttle:30,1')->name('admin.users.reassign');

    Route::post('/admin/recovery', [AccountRecoveryController::class, 'assist'])->middleware('throttle:10,1')->name('admin.recovery');
    Route::post('/admin/activations/{membership}/cancel', [AccountRecoveryController::class, 'resolve'])->whereUuid('membership')->middleware('throttle:10,1')->name('admin.activations.cancel');
    Route::patch('/admin/field-officer-invitations/{invitation}', [FieldOfficerInvitationController::class, 'correct'])->whereUuid('invitation')->middleware('throttle:10,1')->name('admin.invitations.correct');
    Route::get('/admin/field-officer-invitations', [FieldOfficerInvitationController::class, 'index'])->name('admin.invitations.index');
    Route::post('/admin/field-officer-invitations', [FieldOfficerInvitationController::class, 'store'])->middleware('throttle:10,1')->name('admin.invitations.store');
    Route::post('/admin/field-officer-invitations/{invitation}/resend', [FieldOfficerInvitationController::class, 'resend'])
        ->middleware('throttle:10,1')->name('admin.invitations.resend');
    Route::delete('/admin/field-officer-invitations/{invitation}', [FieldOfficerInvitationController::class, 'revoke'])
        ->name('admin.invitations.revoke');

    Route::get('/admin/member-applications/{application}', [MembershipApplicationController::class, 'monitorDetails'])
        ->whereUuid('application')->name('admin.applications.show');
    Route::post('/admin/membership-claims/roster', [MembershipClaimController::class, 'roster'])->middleware('throttle:20,1,roster-search')->name('admin.claims.roster');
    Route::post('/admin/membership-claims/preview', [MembershipClaimController::class, 'preview'])->middleware('throttle:10,1,return-preview')->name('admin.claims.preview');
    Route::get('/admin/membership-claims/confirm', [MembershipClaimController::class, 'confirmReturn'])->name('admin.claims.confirm');
    Route::post('/admin/membership-claims/return', [MembershipClaimController::class, 'linkReturning'])->middleware('throttle:10,1')->name('admin.claims.return');
    Route::get('/admin/membership-claims', [MembershipClaimController::class, 'index'])->name('admin.claims.index');
    Route::get('/admin/membership-claims/{claim}', [MembershipClaimController::class, 'review'])->whereUuid('claim')->name('admin.claims.review');
    Route::post('/admin/membership-claims/{claim}/approve', [MembershipClaimController::class, 'approve'])
        ->whereUuid('claim')->middleware('throttle:15,1')->name('admin.claims.approve');
    Route::post('/admin/membership-activations/{membership}/approve', [MembershipClaimController::class, 'decideActivation'])
        ->whereUuid('membership')->middleware('throttle:15,1')->name('admin.claims.activations.approve');
    Route::post('/admin/membership-activations/{membership}/reject', [MembershipClaimController::class, 'decideActivation'])
        ->whereUuid('membership')->middleware('throttle:15,1')->name('admin.claims.activations.reject');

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
    Route::prefix('/admin/associations/{association}/members')->name('admin.associations.members.')->group(function () {
        Route::get('/', [AssociationMembershipController::class, 'index'])->name('index');
        Route::get('/{membership}', [AssociationMembershipController::class, 'edit'])->name('edit');
        Route::patch('/{membership}', [AssociationMembershipController::class, 'update'])->name('update');
    });
    Route::get('/admin/associations/{association}/president', [AssociationEstablishmentController::class, 'editPresident'])->name('admin.associations.president.edit');
    Route::patch('/admin/associations/{association}/president', [AssociationEstablishmentController::class, 'updatePresident'])->name('admin.associations.president.update');
    Route::patch('/admin/associations/{association}/officers/swap', [AssociationEstablishmentController::class, 'swapPositions'])->name('admin.associations.officers.swap');
    Route::patch('/admin/associations/{association}/registration-reference', [AdminAssociationController::class, 'updateRegistrationReference'])
        ->name('admin.associations.registration-reference.update');
    Route::get('/admin/associations/{association}/registration-reference/attachment', [AdminAssociationController::class, 'downloadRegistrationReference'])
        ->name('admin.associations.registration-reference.download');
    Route::patch('/admin/associations/{association}/description', AssociationDescriptionController::class)->name('admin.associations.description.update');
    Route::get('/admin/associations/{association}', [AdminAssociationController::class, 'show'])->name('admin.associations.show');

    Route::get('/admin/projects', [AdminProjectController::class, 'index'])->name('admin.projects.index');
    Route::get('/admin/projects/create', [ProjectIntakeController::class, 'create'])->name('admin.projects.create');
    Route::post('/admin/projects', [ProjectIntakeController::class, 'retired'])->name('admin.projects.store');
    Route::post('/admin/projects/approval-preview', [ProjectIntakeController::class, 'retired'])
        ->middleware('throttle:10,1')->name('admin.projects.approval.preview');
    Route::prefix('/admin/projects/{project}/photos')->name('admin.projects.photos.')->scopeBindings()->middleware('throttle:60,1,admin-project-photos')->group(function () {
        Route::get('/', [ProjectPhotoController::class, 'index'])->name('index');
        Route::post('/', [ProjectPhotoController::class, 'store'])->name('store');
        Route::get('/{photo}', [ProjectPhotoController::class, 'preview'])->name('preview');
        Route::patch('/{photo}', [ProjectPhotoController::class, 'visibility'])->name('visibility');
    });
    Route::get('/admin/projects/{project}', [AdminProjectController::class, 'show'])->name('admin.projects.show');
    Route::get('/admin/projects/{project}/sites', [ProjectSiteController::class, 'manage'])
        ->name('admin.projects.sites');
    Route::get('/admin/projects/{project}/approval-document', [ProjectIntakeController::class, 'download'])
        ->name('admin.projects.approval.download');
    Route::post('/admin/projects/{project}/harvests', [ProductionCycleController::class, 'retired'])
        ->name('admin.projects.harvests.store');
    Route::post('/admin/projects/{project}/harvests/{harvest}/sales', [ProductionCycleController::class, 'retired'])
        ->name('admin.projects.harvests.sales.store');

    Route::get('/admin/commodities/harvest-windows', [ProductionCycleController::class, 'windows'])->name('admin.commodities.harvest-windows');
    Route::put('/admin/commodities/{commodity}/harvest-window', [ProductionCycleController::class, 'retired'])
        ->whereNumber('commodity')->name('admin.commodities.harvest-window');
    Route::post('/admin/projects/{project}/close', [ProjectActivityController::class, 'retired'])
        ->name('admin.projects.close');
});
