<?php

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
    Route::get('/field-officer/projects/create', [ProjectIntakeController::class, 'create'])->name('field-officer.projects.create');
    Route::post('/field-officer/projects', [ProjectIntakeController::class, 'store'])->name('field-officer.projects.store');
    Route::post('/field-officer/projects/approval-preview', [ProjectIntakeController::class, 'preview'])
        ->middleware('throttle:10,1')->name('field-officer.projects.approval.preview');
    Route::get('/field-officer/projects/{project}/approval-document', [ProjectIntakeController::class, 'download'])
        ->whereNumber('project')->name('field-officer.projects.approval.download');
    Route::get('/field-officer/projects/{project}', [FieldOfficerWorkspaceController::class, 'show'])
        ->whereNumber('project')->name('field-officer.projects.show');

    Route::post('/field-officer/membership-applications/{application}/verify', [MembershipApplicationController::class, 'verify'])
        ->whereNumber('application')->name('membership-applications.verify');
});
