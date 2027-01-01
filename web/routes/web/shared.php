<?php

use App\Http\Controllers\AssociationCoverController;
use App\Http\Controllers\GisWorkspaceController;
use App\Http\Controllers\MembershipApplicationController;
use App\Http\Controllers\ProductionCycleController;
use App\Http\Controllers\ProjectActivityController;
use App\Http\Controllers\ProjectContinuationController;
use App\Http\Controllers\ProjectFinanceController;
use App\Http\Controllers\ProjectHarvestController;
use App\Http\Controllers\ProjectInputBatchController;
use App\Http\Controllers\ProjectInputInventoryController;
use App\Http\Controllers\ProjectInputReceiptController;
use App\Http\Controllers\ProjectProductionController;
use App\Http\Controllers\ProjectSiteController;
use App\Http\Controllers\ProjectSiteReadinessController;
use App\Http\Controllers\ProjectSiteWorkflowController;
use Illuminate\Support\Facades\Route;

Route::match(['post', 'delete'], '/associations/{association}/cover', AssociationCoverController::class)
    ->middleware(['auth:web', 'development-preview', 'role:admin,field_officer,association_member', 'throttle:15,1,association-cover-write'])
    ->name('associations.cover.update');

Route::middleware('auth:web')->prefix('/projects/{project}')
    ->group(function () {
        Route::patch('/dates', [ProjectActivityController::class, 'retired'])->name('projects.dates');
        Route::prefix('/inputs')->name('projects.inputs')->where(['position' => '[1-5]'])->group(function () {
            Route::middleware('development-preview')->scopeBindings()->controller(ProjectInputInventoryController::class)->group(function () {
                Route::get('/', 'index');
                Route::get('/{input}/receipts', 'history')->whereUuid('input')->name('.receipts');
                Route::middleware('throttle:30,1,project-receipt-write')->group(function () {
                    Route::post('/{input}/receipts', 'store')->whereUuid('input')->name('.receipts.store');
                    Route::post('/additional', 'additional')->name('.additional');
                    Route::post('/{input}/receipts/{receipt}/corrections', 'correct')->whereUuid('input')->name('.receipts.correct');
                    Route::post('/{input}/receipts/{receipt}/actions/{action}', 'revise')->whereUuid(['input', 'receipt'])->name('.receipts.revise');
                });
            });
            Route::post('/batches', [ProjectInputReceiptController::class, 'retired'])->name('.schedule');
            Route::post('/batches/{batch}/receipts', [ProjectInputReceiptController::class, 'retired'])->name('.record');
            Route::patch('/batches/{batch}/receipts/{receipt}', [ProjectInputReceiptController::class, 'retired'])->name('.confirm');
            Route::patch('/batches/{batch}', [ProjectInputReceiptController::class, 'retired'])->name('.resume');
            Route::get('/batches/{batch}/receipts/{receipt}/photos/{position}', [ProjectInputBatchController::class, 'photo'])->name('.photo');
        });
        Route::get('/production', [ProductionCycleController::class, 'index'])->name('projects.production');
        Route::post('/production/stocking', [ProductionCycleController::class, 'retired'])->name('projects.production.stocking');
        Route::put('/production/{cycle}/target', [ProductionCycleController::class, 'retired'])->name('projects.production.target');
        Route::prefix('/production')->name('projects.production.')
            ->middleware('development-preview')->scopeBindings()->controller(ProjectProductionController::class)->group(function () {
                Route::get('/stockable-inputs', 'inputs')->name('stockable-inputs');
                Route::get('/preview', 'preview')->middleware('throttle:90,1,production-preview')->name('preview');
                Route::get('/ready-units', 'units')->name('ready-units');
                Route::get('/cycles', 'index')->name('cycles');
                Route::get('/cycles/{cycle}', 'show')->whereUuid('cycle')->name('cycles.show');
                Route::get('/cycles/{cycle}/monitoring', 'monitor')->whereUuid('cycle')->name('cycles.monitoring');
                Route::get('/defaults', 'defaults')->name('defaults');
                Route::middleware('throttle:30,1,project-production-write')->group(function () {
                    Route::post('/units/{unit}/stocking', 'stock')->whereUuid('unit')->name('stock');
                    Route::post('/units/{unit}/registration', 'register')->whereUuid('unit')->name('register');
                    Route::post('/cycles/{cycle}/dimensions', 'dimensions')->whereUuid('cycle')->name('cycles.dimensions');
                    Route::post('/cycles/{cycle}/stocking/corrections', 'correct')->whereUuid('cycle')->name('stocking.correct');
                    Route::post('/cycles/{cycle}/stocking/void', 'void')->whereUuid('cycle')->name('stocking.void');
                    Route::put('/defaults', 'saveDefaults')->name('defaults.save');
                    Route::patch('/cycles/{cycle}/forecast', 'adjust')->whereUuid('cycle')->name('cycles.adjust');
                });
            });
        Route::prefix('/production/cycles/{cycle}')->name('projects.production.cycles.')->whereUuid('cycle')
            ->middleware('development-preview')->scopeBindings()->controller(ProjectHarvestController::class)->group(function () {
                Route::get('/harvests', 'index')->name('harvests');
                Route::get('/harvests/{harvest}', 'show')->whereUuid('harvest')->name('harvests.show');
                Route::get('/production-loss', 'loss')->name('loss');
                Route::get('/performance', 'performance')->name('performance');
                Route::middleware('throttle:30,1,project-production-write')->group(function () {
                    Route::post('/harvests', 'store')->name('harvests.store');
                    Route::post('/harvests/{harvest}/corrections', 'correct')->whereUuid('harvest')->name('harvests.correct');
                    Route::post('/production-loss', 'reportLoss')->name('loss.store');
                    Route::post('/production-loss/actions/{action}', 'decideLoss')
                        ->whereIn('action', ['confirm', 'direct', 'return', 'dismiss', 'withdraw', 'resubmit'])->name('loss.action');
                });
            });
        Route::post('/production/harvests', [ProductionCycleController::class, 'retired'])->name('projects.production.harvests');
        Route::put('/production/harvests/{harvest}', [ProductionCycleController::class, 'retired'])
            ->name('projects.production.harvests.update');
        Route::post('/production/harvests/{harvest}/sales', [ProductionCycleController::class, 'retired'])
            ->name('projects.production.sales');
        Route::put('/production/harvests/{harvest}/sales/{sale}', [ProductionCycleController::class, 'retired'])
            ->name('projects.production.sales.update');
        Route::post('/production/harvests/{harvest}/uses', [ProductionCycleController::class, 'retired'])
            ->name('projects.production.uses');
        Route::put('/production/harvests/{harvest}/uses/{use}', [ProductionCycleController::class, 'retired'])
            ->name('projects.production.uses.update');
        Route::name('projects.finance.')->middleware('development-preview')->scopeBindings()->controller(ProjectFinanceController::class)->group(function () {
            Route::get('/production/cycles/{cycle}/finance', 'summary')->whereUuid('cycle')->name('summary');
            Route::prefix('/production/cycles/{cycle}/harvests/{harvest}')->whereUuid(['cycle', 'harvest'])
                ->middleware('throttle:30,1,project-finance-write')->group(function () {
                    Route::post('/sales', 'sale')->name('sales.store');
                    Route::post('/uses', 'useHarvest')->name('uses.store');
                });
            Route::prefix('/finance')->group(function () {
                Route::get('/sales/{entry}/evidence', 'evidence')->whereUuid('entry')->name('sales.evidence');
                Route::get('/sales/{entry}/changes/{change}/evidence', 'evidence')
                    ->whereUuid(['entry', 'change'])->name('sales.change-evidence');
                Route::get('/{type}/pending', 'pending')->whereIn('type', ['sales', 'uses', 'expenses'])->name('pending');
                Route::get('/{type}', 'index')->name('index');
                Route::get('/{type}/{entry}', 'show')->whereUuid('entry')->name('show');
                Route::middleware('throttle:30,1,project-finance-write')->group(function () {
                    Route::post('/expenses', 'expense')->name('expenses.store');
                    Route::post('/investments', 'invest')->name('investments.store');
                    Route::prefix('/{type}/{entry}')->whereIn('type', ['sales', 'uses', 'expenses'])->whereUuid('entry')->group(function () {
                        Route::post('/review', 'review')->name('review');
                        Route::post('/resubmissions', 'resubmit')->name('resubmit');
                        Route::post('/corrections', 'correct')->name('correct');
                        Route::post('/withdrawals', 'withdraw')->name('withdraw');
                        Route::post('/changes', 'propose')->name('propose');
                        Route::post('/changes/{change}/decision', 'decideChange')->whereUuid('change')->name('decide-change');
                    });
                });
            });
        });
        Route::get('/activity-summary', [ProjectActivityController::class, 'summary'])->name('projects.activity-summary');
        Route::get('/delivery-photos/{photo}', [ProjectInputReceiptController::class, 'photo'])
            ->name('projects.delivery-photos.show');
        Route::get('/receipt-submission-photos/{photo}', [ProjectInputReceiptController::class, 'submissionPhoto'])
            ->name('projects.receipt-submission-photos.show');
        Route::get('/site-readiness', [ProjectSiteReadinessController::class, 'index'])->name('projects.site-readiness');
        Route::put('/sites/{site}/installation', [ProjectSiteController::class, 'retired'])->name('projects.sites.installation');
        Route::patch('/sites/{site}/readiness', [ProjectSiteController::class, 'retired'])->name('projects.sites.readiness');
        Route::middleware('development-preview')->controller(ProjectContinuationController::class)->group(function () {
            Route::prefix('/issues')->name('projects.issues.')->whereUuid(['issue', 'photo'])->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('/flags', 'flags')->name('flags');
                Route::get('/{issue}', 'show')->name('show');
                Route::get('/{issue}/photos/{photo}', 'evidence')->name('evidence');
                Route::middleware('throttle:30,1,project-issue-write')->group(function () {
                    Route::post('/', 'report')->name('store');
                    Route::post('/{issue}/assessment', 'assess')->name('assess');
                    Route::post('/{issue}/resolution', 'resolve')->name('resolve');
                });
            });
            Route::prefix('/status')->name('projects.status.')->group(function () {
                Route::get('/eligibility', 'eligibility')->name('eligibility');
                Route::get('/audit', 'audit')->name('audit');
                Route::middleware('throttle:30,1,project-status-write')->group(function () {
                    foreach (['suspend', 'resume', 'endorse', 'request-resume', 'withdraw', 'approve', 'decline', 'complete', 'reopen'] as $command) {
                        Route::post('/'.$command, 'changeStatus')->name($command)->defaults('command', $command);
                    }
                });
            });
        });
        Route::put('/sites/{site}', [ProjectSiteController::class, 'retired'])->name('projects.sites.update');
        Route::delete('/sites/{site}', [ProjectSiteController::class, 'retired'])->name('projects.sites.destroy');
        Route::prefix('/sites')->name('projects.sites.')->where(['unit' => '[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}'])
            ->middleware('development-preview')->scopeBindings()->controller(ProjectSiteWorkflowController::class)->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('/{site}/installations', 'installations')->name('installations');
                Route::get('/{site}/damage', 'damageHistory')->name('damage');
                Route::get('/{site}/damage/issues', 'damageIssues')->name('damage.issues');
                Route::get('/{site}/units', 'unitIndex')->name('units');
                Route::get('/{site}/units/{unit}/inspections', 'inspections')->name('units.inspections');
                Route::middleware('throttle:30,1,project-site-write')->group(function () {
                    Route::post('/', 'store')->name('store');
                    Route::patch('/{site}/publication', 'setPublication')->name('publication');
                    Route::post('/{site}/installations/start', [ProjectSiteController::class, 'retired'])->name('installations.start');
                    Route::post('/{site}/installations/complete', [ProjectSiteController::class, 'retired'])->name('installations.complete');
                    Route::post('/{site}/production-readiness', 'setReadiness')->name('production-readiness');
                    Route::post('/{site}/damage', 'flagDamage')->name('damage.store');
                    Route::post('/{site}/damage/clear', 'clearDamage')->name('damage.clear');
                    Route::post('/{site}/units', 'createUnit')->name('units.store');
                    Route::post('/{site}/units/{unit}/inspections', 'inspectUnit')->name('units.inspect');
                    Route::post('/{site}/units/{unit}/retire', 'retireUnit')->name('units.retire');
                    Route::post('/{site}/units/{unit}/reactivate', 'reactivateUnit')->name('units.reactivate');
                });
            });
    });

Route::middleware('auth:web')->group(function () {
    Route::get('/project-map', [GisWorkspaceController::class, 'show'])->name('project-map.index');
    Route::get('/project-map/locations/{site}', [GisWorkspaceController::class, 'show'])->name('project-map.locations.show');

    Route::get('/gis', [GisWorkspaceController::class, 'show'])->name('gis.index');
    Route::get('/gis/locations/{site}', [GisWorkspaceController::class, 'show'])->name('gis.locations.show');

    Route::get('/associations/{association}/membership-applications', [MembershipApplicationController::class, 'index'])
        ->name('membership-applications.index');
});
