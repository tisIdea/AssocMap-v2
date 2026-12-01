<?php

use App\Http\Controllers\AccountSecurityController;
use App\Http\Controllers\AdminAreaController;
use App\Http\Controllers\AdminAssociationController;
use App\Http\Controllers\AdminDashboardController;
use App\Http\Controllers\AdminProjectController;
use App\Http\Controllers\AdminSessionController;
use App\Http\Controllers\AssociationEstablishmentController;
use App\Http\Controllers\AssociationMembershipController;
use App\Http\Controllers\FieldOfficerInvitationController;
use App\Http\Controllers\FieldOfficerWorkspaceController;
use App\Http\Controllers\MembershipApplicationController;
use App\Http\Controllers\MembershipClaimController;
use App\Http\Controllers\MemberWorkspaceController;
use App\Http\Controllers\ProjectActivityController;
use App\Http\Controllers\ProjectMonitoringController;
use App\Http\Controllers\ProjectSiteController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/map/project-sites.geojson', [ProjectSiteController::class, 'publicGeoJson'])->name('public.project-sites');
Route::post('/associations/{association}/membership-applications', [MembershipApplicationController::class, 'store'])
    ->whereNumber('association')->middleware('throttle:5,1,membership-application')->name('membership-applications.store');

Route::middleware('guest:web')->group(function () {
    Route::get('/login', [AdminSessionController::class, 'create'])->name('login');
    Route::post('/login', [AdminSessionController::class, 'store'])
        ->middleware('throttle:5,1')->name('login.store');
});

Route::post('/logout', [AdminSessionController::class, 'destroy'])
    ->middleware('auth:web')->name('logout');

Route::middleware('guest:web')->group(function () {
    Route::get('/account/sign-in', [AdminSessionController::class, 'create'])->name('account.login');
    Route::post('/account/sign-in', [AdminSessionController::class, 'store'])->middleware('throttle:5,1,account-sign-in')->name('account.login.store');
});

Route::get('/account/invitations/{token}', [FieldOfficerInvitationController::class, 'show'])
    ->where('token', '[a-f0-9]{64}')->middleware('throttle:15,1')->name('account.invitation.show');
Route::post('/account/invitations/{token}', [FieldOfficerInvitationController::class, 'accept'])
    ->where('token', '[a-f0-9]{64}')->middleware('throttle:5,1,invitation-accept')->name('account.invitation.accept');
Route::get('/account/signup', [MembershipClaimController::class, 'create'])->middleware('throttle:30,1')->name('account.signup');
Route::post('/account/signup', [MembershipClaimController::class, 'store'])->middleware('throttle:5,1,membership-apply')->name('account.signup.store');
Route::get('/account/claims/{token}', [MembershipClaimController::class, 'confirm'])
    ->where('token', '[a-f0-9]{64}')->middleware('throttle:15,1')->name('account.claim.confirm');
Route::post('/account/claims/{token}', [MembershipClaimController::class, 'complete'])
    ->where('token', '[a-f0-9]{64}')->middleware('throttle:5,1,membership-confirm')->name('account.claim.complete');
Route::middleware('guest:web')->group(function () {
    Route::get('/account/forgot-password', [AccountSecurityController::class, 'forgot'])->middleware('throttle:30,1')->name('account.password.forgot');
    Route::post('/account/forgot-password', [AccountSecurityController::class, 'requestReset'])
        ->middleware('throttle:5,1,password-reset-request')->name('account.password.request');
    Route::get('/account/reset-password/{token}', [AccountSecurityController::class, 'resetForm'])
        ->where('token', '[a-f0-9]{64}')->middleware('throttle:15,1,password-reset-view')->name('account.password.reset');
    Route::post('/account/reset-password/{token}', [AccountSecurityController::class, 'reset'])
        ->where('token', '[a-f0-9]{64}')->middleware('throttle:5,1,password-reset-submit')->name('account.password.apply');
});
Route::get('/account/email-change/{side}/{token}', [AccountSecurityController::class, 'showEmailConfirmation'])
    ->whereIn('side', ['old', 'new'])->where('token', '[a-f0-9]{64}')->middleware('throttle:15,1,email-change-view')->name('account.email.confirm');
Route::post('/account/email-change/{side}/{token}', [AccountSecurityController::class, 'confirmEmail'])
    ->whereIn('side', ['old', 'new'])->where('token', '[a-f0-9]{64}')->middleware('throttle:5,1,email-change-confirm')->name('account.email.apply');

Route::middleware(['auth:web', 'system-admin'])->group(function () {
    Route::get('/admin', [AdminDashboardController::class, 'index'])->name('admin');
    Route::get('/admin/field-officer-invitations', [FieldOfficerInvitationController::class, 'index'])->name('admin.invitations.index');
    Route::post('/admin/field-officer-invitations', [FieldOfficerInvitationController::class, 'store'])->middleware('throttle:10,1')->name('admin.invitations.store');
    Route::post('/admin/field-officer-invitations/{invitation}/resend', [FieldOfficerInvitationController::class, 'resend'])
        ->whereNumber('invitation')->middleware('throttle:10,1')->name('admin.invitations.resend');
    Route::delete('/admin/field-officer-invitations/{invitation}', [FieldOfficerInvitationController::class, 'revoke'])
        ->whereNumber('invitation')->name('admin.invitations.revoke');
    Route::get('/admin/membership-claims', [MembershipClaimController::class, 'index'])->name('admin.claims.index');
    Route::get('/admin/membership-claims/{claim}', [MembershipClaimController::class, 'review'])->whereNumber('claim')->name('admin.claims.review');
    Route::post('/admin/membership-claims/{claim}/approve', [MembershipClaimController::class, 'approve'])
        ->whereNumber('claim')->middleware('throttle:15,1')->name('admin.claims.approve');
    Route::get('/admin/areas', [AdminAreaController::class, 'index'])->name('admin.areas.index');
    Route::get('/admin/areas/{municipality}', [AdminAreaController::class, 'show'])->whereNumber('municipality')->name('admin.areas.show');
    Route::get('/admin/associations', [AdminAssociationController::class, 'index'])->name('admin.associations.index');
    Route::get('/admin/associations/create', [AssociationEstablishmentController::class, 'create'])->name('admin.associations.create');
    Route::get('/admin/associations/members-template', [AssociationEstablishmentController::class, 'template'])->name('admin.associations.template');
    Route::post('/admin/associations/preview', [AssociationEstablishmentController::class, 'preview'])->name('admin.associations.preview')->block(10, 10);
    Route::post('/admin/associations/preview/correct', [AssociationEstablishmentController::class, 'correctDemographics'])->name('admin.associations.preview.correct')->block(10, 10);
    Route::post('/admin/associations', [AssociationEstablishmentController::class, 'store'])->name('admin.associations.store')->block(10, 10);
    Route::prefix('/admin/associations/{association}/members')->name('admin.associations.members.')
        ->where(['association' => '[0-9]+', 'membership' => '[0-9]+'])->group(function () {
            Route::get('/', [AssociationMembershipController::class, 'index'])->name('index');
            Route::get('/{membership}', [AssociationMembershipController::class, 'edit'])->name('edit');
            Route::patch('/{membership}', [AssociationMembershipController::class, 'update'])->name('update');
        });
    Route::get('/admin/associations/{association}/president', [AssociationEstablishmentController::class, 'editPresident'])->name('admin.associations.president.edit');
    Route::patch('/admin/associations/{association}/president', [AssociationEstablishmentController::class, 'updatePresident'])->name('admin.associations.president.update');
    Route::get('/admin/associations/{association}', [AdminAssociationController::class, 'show'])->whereNumber('association')->name('admin.associations.show');

    Route::get('/admin/projects', [AdminProjectController::class, 'index'])->name('admin.projects.index');
    Route::get('/admin/projects/create', [AdminProjectController::class, 'create'])->name('admin.projects.create');
    Route::post('/admin/projects', [AdminProjectController::class, 'store'])->name('admin.projects.store');
    Route::get('/admin/projects/{project}', [AdminProjectController::class, 'show'])->whereNumber('project')->name('admin.projects.show');
    Route::get('/admin/projects/{project}/approval-document', [AdminProjectController::class, 'downloadApproval'])
        ->whereNumber('project')->name('admin.projects.approval.download');
    Route::post('/admin/projects/{project}/harvests', [ProjectMonitoringController::class, 'storeHarvest'])
        ->whereNumber('project')->name('admin.projects.harvests.store');
    Route::post('/admin/projects/{project}/harvests/{harvest}/sales', [ProjectMonitoringController::class, 'storeSale'])
        ->whereNumber(['project', 'harvest'])->name('admin.projects.harvests.sales.store');
    Route::post('/admin/projects/{project}/close', [ProjectActivityController::class, 'close'])
        ->whereNumber('project')->name('admin.projects.close');
});

Route::middleware('auth:web')->prefix('/field-officer/projects/{project}')->name('field-officer.projects.')
    ->where(['project' => '[0-9]+', 'training' => '[0-9]+', 'harvest' => '[0-9]+', 'issue' => '[0-9]+'])->group(function () {
        Route::post('/visits', [ProjectMonitoringController::class, 'storeVisit'])->name('visits.store');
        Route::post('/deliveries', [ProjectActivityController::class, 'storeDelivery'])->name('deliveries.store');
        Route::post('/trainings', [ProjectActivityController::class, 'storeTraining'])->name('trainings.store');
        Route::put('/trainings/{training}/attendance', [ProjectActivityController::class, 'storeAttendance'])->name('trainings.attendance');
        Route::post('/harvests', [ProjectMonitoringController::class, 'storeHarvest'])->name('harvests.store');
        Route::post('/harvests/{harvest}/sales', [ProjectMonitoringController::class, 'storeSale'])->name('harvests.sales.store');
        Route::post('/issues/{issue}/resolve', [ProjectActivityController::class, 'resolveIssue'])->name('issues.resolve');
    });

Route::middleware('auth:web')->prefix('/projects/{project}')
    ->where(['project' => '[0-9]+', 'site' => '[0-9]+'])->group(function () {
        Route::get('/monitoring-summary', [ProjectActivityController::class, 'summary'])->name('projects.monitoring-summary');
        Route::get('/issues', [ProjectActivityController::class, 'issues'])->name('projects.issues.index');
        Route::get('/sites', [ProjectSiteController::class, 'index'])->name('projects.sites.index');
        Route::post('/sites', [ProjectSiteController::class, 'store'])->name('projects.sites.store');
        Route::put('/sites/{site}', [ProjectSiteController::class, 'update'])->name('projects.sites.update');
        Route::patch('/sites/{site}/publication', [ProjectSiteController::class, 'setPublication'])->name('projects.sites.publication');
        Route::delete('/sites/{site}', [ProjectSiteController::class, 'destroy'])->name('projects.sites.destroy');
    });

Route::middleware('auth:web')->group(function () {
    Route::get('/account/security', [AccountSecurityController::class, 'edit'])->name('account.security');
    Route::post('/account/security/password', [AccountSecurityController::class, 'changePassword'])
        ->middleware('throttle:5,1,account-password-change')->name('account.password.change');
    Route::post('/account/security/email', [AccountSecurityController::class, 'requestEmailChange'])
        ->middleware('throttle:5,1,account-email-change')->name('account.email.request');
    Route::get('/member', [MemberWorkspaceController::class, 'index'])->name('member.index');
    Route::get('/member/associations/{association}', [MemberWorkspaceController::class, 'show'])->whereNumber('association')->name('member.associations.show');
    Route::get('/field-officer', [FieldOfficerWorkspaceController::class, 'index'])->name('field-officer.index');
    Route::get('/field-officer/projects/{project}', [FieldOfficerWorkspaceController::class, 'show'])
        ->whereNumber('project')->name('field-officer.projects.show');
    Route::get('/associations/{association}/membership-applications', [MembershipApplicationController::class, 'index'])
        ->whereNumber('association')->name('membership-applications.index');
    Route::patch('/member/associations/{association}/membership-applications', [MembershipApplicationController::class, 'setOpen'])
        ->whereNumber('association')->name('membership-applications.open');
    Route::post('/field-officer/membership-applications/{application}/verify', [MembershipApplicationController::class, 'verify'])
        ->whereNumber('application')->name('membership-applications.verify');
    Route::post('/member/membership-applications/{application}/decision', [MembershipApplicationController::class, 'decide'])
        ->whereNumber('application')->name('membership-applications.decide');
    Route::post('/member/projects/{project}/issues', [ProjectActivityController::class, 'reportIssue'])
        ->whereNumber('project')->name('member.projects.issues.store');
});
