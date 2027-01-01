<?php

use App\Http\Controllers\AssociationDescriptionController;
use App\Http\Controllers\AssociationEstablishmentController;
use App\Http\Controllers\AssociationMeetingController;
use App\Http\Controllers\AssociationMembershipController;
use App\Http\Controllers\FieldOfficerAssociationController;
use App\Http\Controllers\FieldOfficerWorkspaceController;
use App\Http\Controllers\MembershipApplicationController;
use App\Http\Controllers\ProductionCycleController;
use App\Http\Controllers\ProjectActivityController;
use App\Http\Controllers\ProjectInputReceiptController;
use App\Http\Controllers\ProjectIntakeController;
use App\Http\Controllers\ProjectSiteStatusController;
use App\Http\Controllers\ProjectVisitController;
use App\Models\AccountRole;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:web', 'role:'.AccountRole::FieldOfficer->value])->prefix('/field-officer/projects/{project}')->name('field-officer.projects.')->group(function () {
    Route::get('/schedule', [FieldOfficerWorkspaceController::class, 'schedule'])->name('schedule');
    Route::put('/deliveries/{delivery}', [ProjectInputReceiptController::class, 'retired'])->name('deliveries.update');
    Route::patch('/deliveries/{delivery}/deferral', [ProjectInputReceiptController::class, 'retired'])->name('deliveries.deferral');
    Route::post('/deliveries/{delivery}/receipts', [ProjectInputReceiptController::class, 'retired'])->name('receipts.store');
    Route::patch('/deliveries/{delivery}/receipts/{receipt}', [ProjectInputReceiptController::class, 'retired'])
        ->name('receipts.update');
    Route::put('/trainings/{training}', [ProjectActivityController::class, 'retired'])->name('trainings.update');
    Route::post('/issues/{issue}/investigate', [ProjectActivityController::class, 'retired'])->name('issues.investigate');
    Route::post('/visits', [ProjectVisitController::class, 'storeVisit'])->name('visits.store');
    Route::post('/deliveries', [ProjectInputReceiptController::class, 'retired'])->name('deliveries.store');
    Route::post('/trainings', [ProjectActivityController::class, 'retired'])->name('trainings.store');
    Route::put('/trainings/{training}/attendance', [ProjectActivityController::class, 'retired'])->name('trainings.attendance');
    Route::post('/harvests', [ProductionCycleController::class, 'retired'])->name('harvests.store');
    Route::post('/harvests/{harvest}/sales', [ProductionCycleController::class, 'retired'])->name('harvests.sales.store');
    Route::post('/issues/{issue}/resolve', [ProjectActivityController::class, 'retired'])->name('issues.resolve');
});

Route::middleware(['auth:web', 'role:'.AccountRole::FieldOfficer->value])->group(function () {
    Route::get('/field', [FieldOfficerWorkspaceController::class, 'dashboard'])->name('field-officer.index');
    Route::get('/field-officer', [FieldOfficerWorkspaceController::class, 'dashboard'])->name('field-officer.legacy');
    Route::prefix('/field-officer/project-status')->name('field-officer.project-status.')->group(function () {
        Route::get('/', ProjectSiteStatusController::class)->name('index');
        Route::get('/locations/{site}', ProjectSiteStatusController::class)->name('locations.show');
    });
    Route::get('/field-officer/associations', [FieldOfficerWorkspaceController::class, 'index'])->name('field-officer.associations.index');
    Route::prefix('/field-officer/associations/{association}')->name('field-officer.associations.')->group(function () {
        Route::get('/', [FieldOfficerAssociationController::class, 'show'])->name('show');
        Route::patch('/description', AssociationDescriptionController::class)->name('description.update');
        Route::get('/officers/appoint', [AssociationEstablishmentController::class, 'editPresident'])->name('officers.appoint');
        Route::patch('/officers/appoint', [AssociationEstablishmentController::class, 'updatePresident'])
            ->middleware('throttle:30,1')->name('officers.update');
        Route::get('/members', [AssociationMembershipController::class, 'index'])->name('members.index');
        Route::get('/members/{membership}', [AssociationMembershipController::class, 'edit'])->name('members.edit');
        Route::patch('/members/{membership}', [AssociationMembershipController::class, 'update'])->name('members.update');
        Route::get('/initial-roster', [FieldOfficerAssociationController::class, 'createRoster'])->name('roster.create');
        Route::get('/initial-roster/template', [AssociationEstablishmentController::class, 'template'])->name('roster.template');
        Route::post('/initial-roster/preview', [AssociationEstablishmentController::class, 'previewPending'])->name('roster.preview')->block(10, 10);
        Route::post('/initial-roster/correct', [AssociationEstablishmentController::class, 'correctDemographics'])->name('roster.correct')->block(10, 10);
        Route::post('/initial-roster', [AssociationEstablishmentController::class, 'store'])->name('roster.store')->block(10, 10);
        Route::patch('/registration-reference', [FieldOfficerAssociationController::class, 'updateReference'])->name('registration-reference.update');
        Route::get('/registration-reference/attachment', [FieldOfficerAssociationController::class, 'downloadReference'])->name('registration-reference.download');
    });
    Route::get('/field-officer/projects/create', [ProjectIntakeController::class, 'create'])->name('field-officer.projects.create');
    Route::post('/field-officer/projects', [ProjectIntakeController::class, 'retired'])->name('field-officer.projects.store');
    Route::post('/field-officer/projects/approval-preview', [ProjectIntakeController::class, 'retired'])
        ->middleware('throttle:10,1')->name('field-officer.projects.approval.preview');
    Route::get('/field-officer/projects/{project}/approval-document', [ProjectIntakeController::class, 'download'])
        ->name('field-officer.projects.approval.download');
    Route::get('/field-officer/projects/{project}', [FieldOfficerWorkspaceController::class, 'show'])
        ->name('field-officer.projects.show');

    Route::get('/field-officer/associations/{association}/attendance-corrections', [AssociationMeetingController::class, 'inbox'])->whereUuid('association')->name('field-officer.corrections');
    Route::post('/field-officer/associations/{association}/attendance-corrections/{correction}', [AssociationMeetingController::class, 'reviewCorrection'])->whereUuid(['association', 'correction'])->middleware('throttle:30,1')->name('field-officer.corrections.decide');
    Route::get('/field-officer/membership-applications/{application}', [MembershipApplicationController::class, 'review'])
        ->name('membership-applications.review');
    Route::post('/field-officer/membership-applications/{application}/tracking-numbers', [MembershipApplicationController::class, 'trackingNumbers'])
        ->whereUuid('application')->middleware('throttle:20,1')->name('membership-applications.tracking-numbers');
    Route::get('/field-officer/membership-applications/{application}/documents/{document}', [MembershipApplicationController::class, 'document'])
        ->whereNumber('document')->name('membership-applications.document');
    Route::post('/field-officer/membership-applications/{application}/decision', [MembershipApplicationController::class, 'decide'])->whereUuid('application')->middleware('throttle:20,1')->name('membership-applications.review-decision');
    Route::post('/field-officer/membership-applications/{application}/verify', [MembershipApplicationController::class, 'verify'])
        ->name('membership-applications.verify');
});
