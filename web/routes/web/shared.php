<?php

use App\Http\Controllers\GisWorkspaceController;
use App\Http\Controllers\MembershipApplicationController;
use App\Http\Controllers\ProductionCycleController;
use App\Http\Controllers\ProjectActivityController;
use App\Http\Controllers\ProjectInputReceiptController;
use App\Http\Controllers\ProjectMonitoringController;
use App\Http\Controllers\ProjectSiteController;
use App\Http\Controllers\ProjectSiteReadinessController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:web')->prefix('/projects/{project}')
    ->where(['project' => '[0-9]+', 'site' => '[0-9]+'])->group(function () {
        Route::get('/production', [ProductionCycleController::class, 'index'])->name('projects.production');
        Route::put('/production/{cycle}/target', [ProductionCycleController::class, 'target'])->whereNumber('cycle')->name('projects.production.target');
        Route::post('/production/harvests', [ProjectMonitoringController::class, 'storeHarvest'])->name('projects.production.harvests');
        Route::put('/production/harvests/{harvest}', [ProjectMonitoringController::class, 'storeHarvest'])
            ->whereNumber('harvest')->name('projects.production.harvests.update');
        Route::post('/production/harvests/{harvest}/sales', [ProjectMonitoringController::class, 'storeSale'])
            ->whereNumber('harvest')->name('projects.production.sales');
        Route::put('/production/harvests/{harvest}/sales/{sale}', [ProjectMonitoringController::class, 'storeSale'])
            ->whereNumber(['harvest', 'sale'])->name('projects.production.sales.update');
        Route::post('/production/harvests/{harvest}/uses', [ProjectMonitoringController::class, 'storeUse'])
            ->whereNumber('harvest')->name('projects.production.uses');
        Route::put('/production/harvests/{harvest}/uses/{use}', [ProjectMonitoringController::class, 'storeUse'])
            ->whereNumber(['harvest', 'use'])->name('projects.production.uses.update');
        Route::get('/monitoring-summary', [ProjectActivityController::class, 'summary'])->name('projects.monitoring-summary');
        Route::get('/delivery-photos/{photo}', [ProjectInputReceiptController::class, 'photo'])
            ->whereNumber('photo')->name('projects.delivery-photos.show');
        Route::get('/receipt-submission-photos/{photo}', [ProjectInputReceiptController::class, 'submissionPhoto'])
            ->whereNumber('photo')->name('projects.receipt-submission-photos.show');
        Route::get('/site-readiness', [ProjectSiteReadinessController::class, 'index'])->name('projects.site-readiness');
        Route::put('/sites/{site}/installation', [ProjectSiteReadinessController::class, 'install'])->name('projects.sites.installation');
        Route::patch('/sites/{site}/readiness', [ProjectSiteReadinessController::class, 'review'])->name('projects.sites.readiness');
        Route::get('/issues', [ProjectActivityController::class, 'issues'])->name('projects.issues.index');
        Route::get('/sites', [ProjectSiteController::class, 'index'])->name('projects.sites.index');
        Route::post('/sites', [ProjectSiteController::class, 'store'])->name('projects.sites.store');
        Route::put('/sites/{site}', [ProjectSiteController::class, 'update'])->name('projects.sites.update');
        Route::patch('/sites/{site}/publication', [ProjectSiteController::class, 'setPublication'])->name('projects.sites.publication');
        Route::delete('/sites/{site}', [ProjectSiteController::class, 'destroy'])->name('projects.sites.destroy');
    });

Route::middleware('auth:web')->group(function () {
    Route::get('/project-map', [GisWorkspaceController::class, 'show'])->name('project-map.index');
    Route::get('/project-map/locations/{site}', [GisWorkspaceController::class, 'show'])->whereNumber('site')->name('project-map.locations.show');

    Route::get('/gis', [GisWorkspaceController::class, 'show'])->name('gis.index');
    Route::get('/gis/locations/{site}', [GisWorkspaceController::class, 'show'])->whereNumber('site')->name('gis.locations.show');

    Route::get('/associations/{association}/membership-applications', [MembershipApplicationController::class, 'index'])
        ->whereNumber('association')->name('membership-applications.index');
});
