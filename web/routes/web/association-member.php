<?php

use App\Http\Controllers\AssociationDescriptionController;
use App\Http\Controllers\AssociationMeetingController;
use App\Http\Controllers\GisWorkspaceController;
use App\Http\Controllers\MemberActivityRecordController;
use App\Http\Controllers\MemberMeetingRecordController;
use App\Http\Controllers\MembershipApplicationController;
use App\Http\Controllers\MemberWorkspaceController;
use App\Http\Controllers\ProjectActivityController;
use App\Http\Controllers\ProjectInputReceiptController;
use App\Http\Controllers\ProjectWorkspaceController;
use App\Models\AccountRole;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:web', 'role:'.AccountRole::AssociationMember->value])->group(function () {
    Route::get('/association', [MemberWorkspaceController::class, 'index'])->name('member.index');
    Route::get('/member', [MemberWorkspaceController::class, 'index'])->name('member.legacy');
    Route::prefix('/member/project-map')->name('member.project-map.')->group(function () {
        Route::get('/', [GisWorkspaceController::class, 'show'])->name('index');
        Route::get('/locations/{site}', [GisWorkspaceController::class, 'show'])->name('locations.show');
    });
    Route::prefix('/member/project-status')->name('member.project-status.')->group(function () {
        Route::get('/', [GisWorkspaceController::class, 'show'])->name('index');
        Route::get('/locations/{site}', [GisWorkspaceController::class, 'show'])->name('locations.show');
    });
    Route::prefix('/member/associations/{association}')->group(function () {
        Route::patch('/description', AssociationDescriptionController::class)->name('member.associations.description.update');
        Route::get('/activities', [MemberWorkspaceController::class, 'activities'])->name('member.activities');
        Route::post('/meetings/{meeting}/corrections', [AssociationMeetingController::class, 'correction'])->whereUuid(['association', 'meeting'])->middleware('throttle:30,1')->name('member.meetings.correction');
        Route::get('/applicants', [MembershipApplicationController::class, 'attendance'])->name('membership-applications.attendance');
        Route::get('/roster', [MemberWorkspaceController::class, 'roster'])->name('member.associations.roster');
        Route::patch('/roster/{membership}', [MemberWorkspaceController::class, 'changeMembership'])
            ->whereUuid(['association', 'membership'])->middleware('throttle:30,1')->name('member.associations.roster.lifecycle');
        Route::get('/meetings', [AssociationMeetingController::class, 'index'])->name('member.meetings');
        Route::post('/meetings', [AssociationMeetingController::class, 'schedule'])->name('member.meetings.schedule');
        Route::put('/meetings/{meeting}/attendance', [AssociationMeetingController::class, 'attendance'])
            ->name('member.meetings.attendance');
        Route::patch('/meetings/{meeting}', [AssociationMeetingController::class, 'decide'])
            ->name('member.meetings.decide');
    });
    Route::get('/member/projects/{project}', [ProjectWorkspaceController::class, 'show'])->name('member.projects.show');
    Route::get('/member/projects/{project}/training-attendance', [ProjectActivityController::class, 'trainingAttendance'])
        ->name('member.training-attendance');
    Route::get('/member/projects/{project}/activities/{kind}/{activity}', [MemberActivityRecordController::class, 'project'])
        ->whereIn('kind', ['deliveries', 'trainings'])->name('member.project-activity');
    Route::post('/member/projects/{project}/deliveries/{delivery}/receipts', [ProjectInputReceiptController::class, 'retired'])
        ->name('member.projects.receipts.submit');
    Route::get('/member/associations/{association}/meetings/{meeting}', MemberMeetingRecordController::class)
        ->name('member.meeting-record');
    Route::put('/member/projects/{project}/trainings/{training}/attendance', [ProjectActivityController::class, 'retired'])
        ->name('member.training-attendance.store');
    Route::post('/member/projects/{project}/official-issues', [ProjectActivityController::class, 'retired'])
        ->name('member.projects.issues.log');
    Route::patch('/member/projects/{project}/issue-reports/{report}', [ProjectActivityController::class, 'retired'])
        ->name('member.projects.issues.review');
    Route::get('/member/associations/{association}', [MemberWorkspaceController::class, 'show'])->name('member.associations.show');

    Route::patch('/member/associations/{association}/membership-applications', [MembershipApplicationController::class, 'setOpen'])
        ->name('membership-applications.open');
    Route::post('/member/membership-applications/{application}/decision', fn () => abort(403))
        ->name('membership-applications.decide');
    Route::post('/member/projects/{project}/issues', [ProjectActivityController::class, 'retired'])
        ->name('member.projects.issues.store');
});
