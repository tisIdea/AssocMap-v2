<?php

use App\Http\Controllers\AssociationEstablishmentController;
use App\Http\Controllers\AssociationMembershipController;
use App\Http\Controllers\FieldOfficerAssociationController;
use App\Http\Controllers\FieldOfficerWorkspaceController;
use App\Http\Controllers\MembershipApplicationController;
use App\Http\Controllers\ProjectActivityController;
use App\Http\Controllers\ProjectInputReceiptController;
use App\Http\Controllers\ProjectIntakeController;
use App\Http\Controllers\ProjectMonitoringController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:web')->prefix('/field-officer/projects/{project}')->name('field-officer.projects.')
    ->where(['project' => '[0-9]+', 'delivery' => '[0-9]+', 'training' => '[0-9]+', 'harvest' => '[0-9]+', 'issue' => '[0-9]+'])->group(function () {
        Route::get('/schedule', [FieldOfficerWorkspaceController::class, 'schedule'])->name('schedule');
        Route::put('/deliveries/{delivery}', [ProjectActivityController::class, 'updateDelivery'])->name('deliveries.update');
        Route::patch('/deliveries/{delivery}/deferral', [ProjectActivityController::class, 'deliveryDeferral'])->name('deliveries.deferral');
        Route::post('/deliveries/{delivery}/receipts', [ProjectInputReceiptController::class, 'store'])->name('receipts.store');
        Route::patch('/deliveries/{delivery}/receipts/{receipt}', [ProjectInputReceiptController::class, 'update'])
            ->whereNumber('receipt')->name('receipts.update');
        Route::put('/trainings/{training}', [ProjectActivityController::class, 'updateTraining'])->name('trainings.update');
        Route::post('/issues/{issue}/investigate', [ProjectActivityController::class, 'investigateIssue'])->name('issues.investigate');
        Route::post('/visits', [ProjectMonitoringController::class, 'storeVisit'])->name('visits.store');
        Route::post('/deliveries', [ProjectActivityController::class, 'storeDelivery'])->name('deliveries.store');
        Route::post('/trainings', [ProjectActivityController::class, 'storeTraining'])->name('trainings.store');
        Route::put('/trainings/{training}/attendance', [ProjectActivityController::class, 'storeAttendance'])->name('trainings.attendance');
        Route::post('/harvests', [ProjectMonitoringController::class, 'storeHarvest'])->name('harvests.store');
        Route::post('/harvests/{harvest}/sales', [ProjectMonitoringController::class, 'storeSale'])->name('harvests.sales.store');
        Route::post('/issues/{issue}/resolve', [ProjectActivityController::class, 'resolveIssue'])->name('issues.resolve');
    });

Route::middleware('auth:web')->group(function () {
    Route::get('/field-officer', [FieldOfficerWorkspaceController::class, 'index'])->name('field-officer.index');
    Route::get('/field-officer/associations', [FieldOfficerWorkspaceController::class, 'index'])->name('field-officer.associations.index');
    Route::prefix('/field-officer/associations/{association}')->name('field-officer.associations.')
        ->where(['association' => '[0-9]+', 'membership' => '[0-9]+'])->group(function () {
            Route::get('/', [FieldOfficerAssociationController::class, 'show'])->name('show');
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
    Route::post('/field-officer/projects', [ProjectIntakeController::class, 'store'])->name('field-officer.projects.store');
    Route::post('/field-officer/projects/approval-preview', [ProjectIntakeController::class, 'preview'])
        ->middleware('throttle:10,1')->name('field-officer.projects.approval.preview');
    Route::get('/field-officer/projects/{project}/approval-document', [ProjectIntakeController::class, 'download'])
        ->whereNumber('project')->name('field-officer.projects.approval.download');
    Route::get('/field-officer/projects/{project}', [FieldOfficerWorkspaceController::class, 'show'])
        ->whereNumber('project')->name('field-officer.projects.show');

    Route::get('/field-officer/membership-applications/{application}', [MembershipApplicationController::class, 'review'])
        ->whereNumber('application')->name('membership-applications.review');
    Route::get('/field-officer/membership-applications/{application}/documents/{document}', [MembershipApplicationController::class, 'document'])
        ->whereNumber(['application', 'document'])->name('membership-applications.document');
    Route::post('/field-officer/membership-applications/{application}/verify', [MembershipApplicationController::class, 'verify'])
        ->whereNumber('application')->name('membership-applications.verify');
});
