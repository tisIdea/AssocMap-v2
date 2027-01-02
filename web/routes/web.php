<?php

use App\Http\Controllers\AccountLoginHistoryController;
use App\Http\Controllers\AccountSecurityController;
use App\Http\Controllers\AdminAreaController;
use App\Http\Controllers\AdminAssociationController;
use App\Http\Controllers\AdminAuditExportController;
use App\Http\Controllers\AdminAuditLogController;
use App\Http\Controllers\AdminDashboardController;
use App\Http\Controllers\AdminProjectController;
use App\Http\Controllers\AdminProjectHistoryController;
use App\Http\Controllers\AdminSessionController;
use App\Http\Controllers\AssociationDiscoveryController;
use App\Http\Controllers\AssociationEstablishmentController;
use App\Http\Controllers\AssociationMeetingController;
use App\Http\Controllers\AssociationMembershipController;
use App\Http\Controllers\FieldOfficerInvitationController;
use App\Http\Controllers\FieldOfficerWorkspaceController;
use App\Http\Controllers\GisWorkspaceController;
use App\Http\Controllers\MembershipApplicationController;
use App\Http\Controllers\MembershipClaimController;
use App\Http\Controllers\MembershipTrackingController;
use App\Http\Controllers\MemberWorkspaceController;
use App\Http\Controllers\ProductionCycleController;
use App\Http\Controllers\ProjectActivityController;
use App\Http\Controllers\ProjectMonitoringController;
use App\Http\Controllers\ProjectPhotoController;
use App\Http\Controllers\ProjectSiteController;
use App\Http\Controllers\PublicMembershipApplicationController;
use App\Http\Controllers\QrAttendanceController;
use App\Http\Controllers\ReportingPreviewController;
use App\Http\Middleware\DevelopmentPreview;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::view('/', 'public.landing')->name('home');
Route::get('/reporting-preview', ReportingPreviewController::class)->name('reporting-preview.index');
Route::get('/application', [AssociationDiscoveryController::class, 'municipalities'])->name('public.application');
Route::get('/application/municipalities', [AssociationDiscoveryController::class, 'chooseMunicipality'])->name('public.application.municipality.choose');
Route::get('/application/municipalities/{municipality}', [AssociationDiscoveryController::class, 'associations'])
    ->whereNumber('municipality')->name('public.application.associations');
Route::get('/application/municipalities/{municipality}/associations/{association}', [AssociationDiscoveryController::class, 'profile'])
    ->whereNumber(['municipality', 'association'])->name('public.application.profile');
Route::post('/application/municipalities/{municipality}/associations/{association}/apply', [AssociationDiscoveryController::class, 'start'])
    ->whereNumber(['municipality', 'association'])->name('public.application.start');
Route::get('/application/form', [AssociationDiscoveryController::class, 'form'])->name('public.application.form');
Route::get('/application/project-photos/{photo}', [ProjectPhotoController::class, 'show'])->whereNumber('photo')->name('public.application.photo');
Route::get('/application/preview', [AssociationDiscoveryController::class, 'preview'])->name('public.application.preview');
Route::post('/application', [PublicMembershipApplicationController::class, 'store'])->middleware('throttle:5,1')->name('public.application.store');
Route::get('/track-application', fn () => response()->view('public.application-tracking')->header('Cache-Control', 'no-store, private'))->name('public.application.tracking');
Route::post('/track-application', [MembershipTrackingController::class, 'lookup'])->middleware('throttle:5,1')->block(10, 10)->name('public.application.tracking.lookup');
Route::post('/track-application/meetings', [QrAttendanceController::class, 'tracking'])->middleware('throttle:20,1')->block(10, 10)->name('public.tracking.meetings');
Route::post('/track-application/qr', [QrAttendanceController::class, 'issue'])->middleware('throttle:600,1')->block(10, 10)->name('public.tracking.qr');
Route::post('/track-application/reset', [QrAttendanceController::class, 'reset'])->middleware('throttle:10,1')->block(10, 10)->name('public.tracking.reset');
Route::view('/privacy-notice', 'public.policy', ['policy' => 'privacy'])->name('public.privacy');
Route::view('/terms-of-use', 'public.policy', ['policy' => 'terms'])->name('public.terms');
Route::post('/_development/testing', function (Request $request) {
    abort_unless(DevelopmentPreview::available($request), 404);
    $data = $request->validate(['enabled' => ['required', 'boolean']]);
    $request->session()->put('development_preview', (bool) $data['enabled']);

    return response()->json(['enabled' => (bool) $data['enabled']])->header('Cache-Control', 'no-store');
})->name('development.testing');

Route::view('/map', 'public-map')->name('public.map');
Route::get('/map/project-sites.geojson', [ProjectSiteController::class, 'publicGeoJson'])->name('public.project-sites');
Route::post('/map/project-sites/{site}/route', [ProjectSiteController::class, 'publicRoute'])
    ->whereNumber('site')->middleware('throttle:10,1,public-project-route')->name('public.project-sites.route');
Route::get('/map/associations/{association}', [AssociationDiscoveryController::class, 'mapDetails'])->whereNumber('association')->name('public.map.association');
Route::get('/application/municipalities/{municipality}/associations/{association}/map', [AssociationDiscoveryController::class, 'map'])
    ->whereNumber(['municipality', 'association'])->name('public.application.map');
Route::post('/associations/{association}/membership-applications', [PublicMembershipApplicationController::class, 'store'])
    ->whereNumber('association')->middleware('throttle:5,1,membership-application')->name('membership-applications.store');

Route::middleware('guest:web')->group(function () {
    Route::get('/login', [AdminSessionController::class, 'create'])->name('login');
    Route::post('/login', [AdminSessionController::class, 'store'])
        ->middleware('throttle:5,1,workspace-sign-in')->name('login.store');
});

Route::post('/logout', [AdminSessionController::class, 'destroy'])
    ->middleware('auth:web')->name('logout');

Route::middleware('guest:web')->group(function () {
    Route::get('/account/sign-in', [AdminSessionController::class, 'create'])->name('account.login');
    Route::post('/account/sign-in', [AdminSessionController::class, 'store'])->middleware('throttle:5,1,workspace-sign-in')->name('account.login.store');
});

Route::get('/account/invitations/{token}', [FieldOfficerInvitationController::class, 'show'])
    ->where('token', '[a-f0-9]{64}')->middleware(['signed', 'throttle:15,1'])->name('account.invitation.show');
Route::post('/account/invitations/{token}', [FieldOfficerInvitationController::class, 'accept'])
    ->where('token', '[a-f0-9]{64}')->middleware(['signed', 'throttle:5,1,invitation-accept'])->name('account.invitation.accept');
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

// Global audit data requires a real authenticated administrator, including during local previews.
Route::middleware(['auth:web', 'system-admin'])->prefix('admin/audit-logs')->name('admin.audit-logs.')->group(function () {
    Route::get('/', [AdminAuditLogController::class, 'index'])->name('index');
    Route::get('/export', AdminAuditExportController::class)->middleware('throttle:10,1')->name('export');
    // The printable report shares the CSV controller and administrator checks.
    Route::get('/export/print', AdminAuditExportController::class)->middleware('throttle:10,1')->name('export.print');
    Route::get('/{id}', [AdminAuditLogController::class, 'show'])->whereUuid('id')->name('show');
});

Route::middleware(['development-preview', 'auth:web', 'system-admin'])->group(function () {
    // Record history follows the same administrator authorization as project details.
    Route::get('/admin/projects/{project}/history', AdminProjectHistoryController::class)->whereNumber('project')->name('admin.projects.history');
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
    Route::patch('/admin/associations/{association}/description', [AdminAssociationController::class, 'updateDescription'])->whereNumber('association')->name('admin.associations.description.update');
    Route::get('/admin/associations/{association}', [AdminAssociationController::class, 'show'])->where('association', '(?:[0-9]+|[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12})')->name('admin.associations.show');

    Route::get('/admin/projects', [AdminProjectController::class, 'index'])->name('admin.projects.index');
    Route::get('/admin/projects/create', [AdminProjectController::class, 'create'])->name('admin.projects.create');
    Route::post('/admin/projects', [AdminProjectController::class, 'store'])->name('admin.projects.store');
    Route::get('/admin/projects/{project}', [AdminProjectController::class, 'show'])->whereNumber('project')->name('admin.projects.show');
    Route::prefix('/admin/projects/{project}/photos')->where(['project' => '[0-9]+', 'photo' => '[0-9]+'])->name('admin.projects.photos.')->group(function () {
        Route::get('/', [ProjectPhotoController::class, 'index'])->name('index');
        Route::post('/', [ProjectPhotoController::class, 'store'])->name('store');
        Route::get('/{photo}', [ProjectPhotoController::class, 'preview'])->name('preview');
        Route::patch('/{photo}', [ProjectPhotoController::class, 'visibility'])->name('visibility');
    });
    Route::get('/admin/projects/{project}/sites', [ProjectSiteController::class, 'manage'])
        ->whereNumber('project')->name('admin.projects.sites');
    Route::get('/admin/projects/{project}/approval-document', [AdminProjectController::class, 'downloadApproval'])
        ->whereNumber('project')->name('admin.projects.approval.download');
    Route::post('/admin/projects/{project}/harvests', [ProjectMonitoringController::class, 'storeHarvest'])
        ->whereNumber('project')->name('admin.projects.harvests.store');
    Route::post('/admin/projects/{project}/harvests/{harvest}/sales', [ProjectMonitoringController::class, 'storeSale'])
        ->whereNumber(['project', 'harvest'])->name('admin.projects.harvests.sales.store');
    Route::get('/admin/commodities/harvest-windows', [ProductionCycleController::class, 'windows'])->name('admin.commodities.harvest-windows');
    Route::put('/admin/commodities/{commodity}/harvest-window', [ProductionCycleController::class, 'configure'])
        ->whereNumber('commodity')->name('admin.commodities.harvest-window');
    Route::post('/admin/projects/{project}/close', [ProjectActivityController::class, 'close'])
        ->whereNumber('project')->name('admin.projects.close');
});

Route::middleware('auth:web')->prefix('/field-officer/projects/{project}')->name('field-officer.projects.')
    ->where(['project' => '[0-9]+', 'delivery' => '[0-9]+', 'training' => '[0-9]+', 'harvest' => '[0-9]+', 'issue' => '[0-9]+'])->group(function () {
        Route::get('/schedule', [FieldOfficerWorkspaceController::class, 'schedule'])->name('schedule');
        Route::put('/deliveries/{delivery}', [ProjectActivityController::class, 'updateDelivery'])->name('deliveries.update');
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
        Route::get('/issues', [ProjectActivityController::class, 'issues'])->name('projects.issues.index');
        Route::get('/sites', [ProjectSiteController::class, 'index'])->name('projects.sites.index');
        Route::post('/sites', [ProjectSiteController::class, 'store'])->name('projects.sites.store');
        Route::put('/sites/{site}', [ProjectSiteController::class, 'update'])->name('projects.sites.update');
        Route::delete('/sites/{site}', [ProjectSiteController::class, 'destroy'])->name('projects.sites.destroy');
    });

Route::middleware('auth:web')->group(function () {
    // Login history is always scoped to the signed-in account.
    Route::get('/account/login-history', AccountLoginHistoryController::class)->name('account.login-history');
    Route::get('/gis', [GisWorkspaceController::class, 'show'])->name('gis.index');
    Route::get('/gis/locations/{site}', [GisWorkspaceController::class, 'show'])->whereNumber('site')->name('gis.locations.show');
    Route::get('/account/security', [AccountSecurityController::class, 'edit'])->name('account.security');
    Route::post('/account/security/password', [AccountSecurityController::class, 'changePassword'])
        ->middleware('throttle:5,1,account-password-change')->name('account.password.change');
    Route::post('/account/security/email', [AccountSecurityController::class, 'requestEmailChange'])
        ->middleware('throttle:5,1,account-email-change')->name('account.email.request');
    Route::get('/member', [MemberWorkspaceController::class, 'index'])->name('member.index');
    Route::prefix('/member/associations/{association}')->where(['association' => '(?:[0-9]+|[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12})'])->group(function () {
        Route::get('/activities', [MemberWorkspaceController::class, 'activities'])->name('member.activities');
        Route::get('/meetings', [AssociationMeetingController::class, 'index'])->name('member.meetings');
        Route::post('/meetings', [AssociationMeetingController::class, 'schedule'])->name('member.meetings.schedule');
        Route::put('/meetings/{meeting}/attendance', [AssociationMeetingController::class, 'attendance'])
            ->where('meeting', '(?:[0-9]+|[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12})')->name('member.meetings.attendance');
        Route::patch('/meetings/{meeting}', [AssociationMeetingController::class, 'decide'])
            ->where('meeting', '(?:[0-9]+|[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12})')->name('member.meetings.decide');
        Route::prefix('/meetings/{meeting}/qr')->where(['meeting' => '(?:[0-9]+|[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12})'])->middleware('throttle:60,1')->group(function () {
            Route::post('/open', [QrAttendanceController::class, 'open'])->name('member.meetings.qr.open');
            Route::post('/scan', [QrAttendanceController::class, 'scan'])->name('member.meetings.qr.scan');
            Route::post('/confirm', [QrAttendanceController::class, 'confirm'])->name('member.meetings.qr.confirm');
            Route::post('/summary', [QrAttendanceController::class, 'summary'])->name('member.meetings.qr.summary');
        });
    });
    Route::get('/member/projects/{project}/training-attendance', [ProjectActivityController::class, 'trainingAttendance'])
        ->whereNumber('project')->name('member.training-attendance');
    Route::put('/member/projects/{project}/trainings/{training}/attendance', [ProjectActivityController::class, 'storeAttendance'])
        ->whereNumber(['project', 'training'])->name('member.training-attendance.store');
    Route::post('/member/projects/{project}/official-issues', [ProjectActivityController::class, 'logIssue'])
        ->whereNumber('project')->name('member.projects.issues.log');
    Route::patch('/member/projects/{project}/issue-reports/{report}', [ProjectActivityController::class, 'reviewIssue'])
        ->whereNumber(['project', 'report'])->name('member.projects.issues.review');
    Route::get('/member/associations/{association}', [MemberWorkspaceController::class, 'show'])->where('association', '(?:[0-9]+|[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12})')->name('member.associations.show');
    Route::get('/field-officer', [FieldOfficerWorkspaceController::class, 'index'])->name('field-officer.index');
    Route::get('/field-officer/projects/{project}', [FieldOfficerWorkspaceController::class, 'show'])
        ->whereNumber('project')->name('field-officer.projects.show');
    Route::get('/associations/{association}/membership-applications', [MembershipApplicationController::class, 'index'])
        ->where('association', '(?:[0-9]+|[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12})')->name('membership-applications.index');
    Route::patch('/member/associations/{association}/membership-applications', [MembershipApplicationController::class, 'setOpen'])
        ->where('association', '(?:[0-9]+|[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12})')->name('membership-applications.open');
    Route::post('/field-officer/membership-applications/{application}/verify', [MembershipApplicationController::class, 'verify'])
        ->where('application', '(?:[0-9]+|[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12})')->name('membership-applications.verify');
    Route::get('/field-officer/membership-applications/{application}', [MembershipApplicationController::class, 'review'])
        ->where('application', '(?:[0-9]+|[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12})')->name('membership-applications.review');
    Route::get('/field-officer/membership-applications/{application}/documents/{document}', [MembershipApplicationController::class, 'document'])
        ->whereNumber(['application', 'document'])->name('membership-applications.document');
    Route::post('/member/membership-applications/{application}/decision', [MembershipApplicationController::class, 'decide'])
        ->where('application', '(?:[0-9]+|[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12})')->name('membership-applications.decide');
    Route::post('/member/projects/{project}/issues', [ProjectActivityController::class, 'reportIssue'])
        ->whereNumber('project')->name('member.projects.issues.store');
});
