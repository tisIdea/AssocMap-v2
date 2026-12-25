<?php

use App\Http\Controllers\ProjectApprovalReviewController;
use App\Http\Controllers\ProjectTrainingScheduleController;
use App\Http\Controllers\ProjectWorkspaceController;
use App\Http\Controllers\WorkspaceDirectoryController;
use App\Models\AccountRole;
use Illuminate\Support\Facades\Route;

foreach (['activity', 'application', 'association', 'batch', 'claim', 'cycle', 'delivery', 'harvest', 'invitation', 'issue', 'meeting', 'membership', 'photo', 'project', 'receipt', 'report', 'review', 'sale', 'site', 'training', 'use'] as $parameter) {
    Route::pattern($parameter, '[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}');
}

require __DIR__.'/web/public.php';
require __DIR__.'/web/auth-account.php';
require __DIR__.'/web/system-admin.php';
require __DIR__.'/web/field-officer.php';
require __DIR__.'/web/association-member.php';
require __DIR__.'/web/shared.php';

Route::prefix('/projects/{project}/training-sessions')->name('projects.training-sessions.')
    ->middleware(['auth:web', 'development-preview', 'throttle:30,1'])
    ->controller(ProjectTrainingScheduleController::class)->group(function (): void {
        Route::post('/', 'store')->name('store');
        Route::post('/{training}/details', 'update')->name('update');
        Route::post('/{training}/cancellation', 'cancel')->name('cancel');
    });

Route::middleware(['development-preview', 'auth:web', 'role:'.AccountRole::Admin->value.','.AccountRole::FieldOfficer->value])
    ->controller(ProjectApprovalReviewController::class)->group(function (): void {
        Route::prefix('projects/approval-reviews')->name('projects.approval-reviews.')->group(function (): void {
            Route::post('/', 'store')->middleware('throttle:10,1,approval-review-write')->name('store');
            Route::get('/sources/{association}', 'sources')->middleware('throttle:60,1,approval-review-read')->name('sources');
            Route::get('/{review}/associations/{association}/match', 'matchPreview')->whereUuid('review')
                ->middleware('throttle:60,1,approval-review-read')->name('match');
            Route::get('/{review}', 'show')->middleware('throttle:60,1,approval-review-read')->name('show');
            Route::get('/{review}/associations/{association}', 'select')->middleware('throttle:60,1,approval-review-read')->name('select');
            Route::get('/{review}/document', 'download')->middleware('throttle:10,1,approval-review-download')->name('download');
            Route::post('/{review}/retry', 'retry')->middleware('throttle:10,1,approval-review-write')->name('retry');
            Route::post('/{review}/associations/{association}/confirm', 'confirm')
                ->middleware('throttle:10,1,approval-review-write')->name('confirm');
        });
        Route::post('/projects/{project}/allocations/{input}/void', 'void')->whereUuid('input')->scopeBindings()
            ->middleware('throttle:10,1,approval-review-write')->name('projects.approval-allocations.void');
    });

// Register the role-specific directories declared in config/workspaces.php.
$contextPages = [
    'admin' => ['members' => 'Registered Members', 'issues' => 'Issues'],
    'field-officer' => ['association-officers' => 'Association Officers', 'members' => 'Member Management', 'visits' => 'Project Visits', 'issues' => 'Issues'],
    'member' => ['member-applications' => 'Member Applications', 'monitoring' => 'Project Records', 'gis' => 'Project Map'],
];

foreach (array_keys($contextPages) as $workspace) {
    $groups = config('workspaces.'.$workspace);
    $role = match ($workspace) {
        'admin' => AccountRole::Admin,
        'field-officer' => AccountRole::FieldOfficer,
        'member' => AccountRole::AssociationMember,
    };
    $middleware = ['auth:web', 'role:'.$role->value];
    $pages = $contextPages[$workspace] + ['trainings' => 'Trainings', 'program-activities' => 'Program Activities'];
    Route::prefix($workspace)->middleware($middleware)->group(function () use ($workspace, $groups, $pages): void {
        $namePrefix = $workspace.'.workspace.';
        foreach (array_merge(...array_values($groups)) as [$title, , $name]) {
            if (str_starts_with($name, $namePrefix)) {
                $pages[substr($name, strlen($namePrefix))] = $title;
            }
        }

        foreach ($pages as $page => $title) {
            $action = $page === 'projects' ? [ProjectWorkspaceController::class, 'index'] : WorkspaceDirectoryController::class;
            Route::get($page, $action)->name($namePrefix.$page)
                ->defaults('workspace', $workspace)->defaults('page', $page)->defaults('title', $title);
        }
    });
}
