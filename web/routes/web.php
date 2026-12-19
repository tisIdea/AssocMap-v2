<?php

use App\Http\Controllers\WorkspaceDirectoryController;
use App\Models\AccountRole;
use Illuminate\Support\Facades\Route;

foreach (['activity', 'application', 'association', 'batch', 'claim', 'cycle', 'delivery', 'harvest', 'invitation', 'issue', 'meeting', 'membership', 'photo', 'project', 'receipt', 'report', 'sale', 'site', 'training', 'use'] as $parameter) {
    Route::pattern($parameter, '[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}');
}

require __DIR__.'/web/public.php';
require __DIR__.'/web/auth-account.php';
require __DIR__.'/web/system-admin.php';
require __DIR__.'/web/field-officer.php';
require __DIR__.'/web/association-member.php';
require __DIR__.'/web/shared.php';

// Register the role-specific directories declared in config/workspaces.php.
$contextPages = [
    'admin' => ['members' => 'Registered Members', 'issues' => 'Issues'],
    'field-officer' => ['association-officers' => 'Association Officers', 'members' => 'Member Management'],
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
            Route::get($page, WorkspaceDirectoryController::class)->name($namePrefix.$page)
                ->defaults('workspace', $workspace)->defaults('page', $page)->defaults('title', $title);
        }
    });
}
