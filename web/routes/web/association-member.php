<?php

use App\Http\Controllers\AssociationMeetingController;
use App\Http\Controllers\MembershipApplicationController;
use App\Http\Controllers\MemberWorkspaceController;
use App\Http\Controllers\ProjectActivityController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:web')->group(function () {
    Route::get('/member', [MemberWorkspaceController::class, 'index'])->name('member.index');
    Route::prefix('/member/associations/{association}')->whereNumber('association')->group(function () {
        Route::get('/activities', [MemberWorkspaceController::class, 'activities'])->name('member.activities');
        Route::get('/meetings', [AssociationMeetingController::class, 'index'])->name('member.meetings');
        Route::post('/meetings', [AssociationMeetingController::class, 'schedule'])->name('member.meetings.schedule');
        Route::put('/meetings/{meeting}/attendance', [AssociationMeetingController::class, 'attendance'])
            ->whereNumber('meeting')->name('member.meetings.attendance');
        Route::patch('/meetings/{meeting}', [AssociationMeetingController::class, 'decide'])
            ->whereNumber('meeting')->name('member.meetings.decide');
    });
    Route::get('/member/projects/{project}/training-attendance', [ProjectActivityController::class, 'trainingAttendance'])
        ->whereNumber('project')->name('member.training-attendance');
    Route::put('/member/projects/{project}/trainings/{training}/attendance', [ProjectActivityController::class, 'storeAttendance'])
        ->whereNumber(['project', 'training'])->name('member.training-attendance.store');
    Route::post('/member/projects/{project}/official-issues', [ProjectActivityController::class, 'logIssue'])
        ->whereNumber('project')->name('member.projects.issues.log');
    Route::patch('/member/projects/{project}/issue-reports/{report}', [ProjectActivityController::class, 'reviewIssue'])
        ->whereNumber(['project', 'report'])->name('member.projects.issues.review');
    Route::get('/member/associations/{association}', [MemberWorkspaceController::class, 'show'])->whereNumber('association')->name('member.associations.show');

    Route::patch('/member/associations/{association}/membership-applications', [MembershipApplicationController::class, 'setOpen'])
        ->whereNumber('association')->name('membership-applications.open');
    Route::post('/member/membership-applications/{application}/decision', [MembershipApplicationController::class, 'decide'])
        ->whereNumber('application')->name('membership-applications.decide');
    Route::post('/member/projects/{project}/issues', [ProjectActivityController::class, 'reportIssue'])
        ->whereNumber('project')->name('member.projects.issues.store');
});
