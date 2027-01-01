<?php

use App\Http\Controllers\AccountRecoveryController;
use App\Http\Controllers\AccountSecurityController;
use App\Http\Controllers\AdminSessionController;
use App\Http\Controllers\FieldOfficerInvitationController;
use App\Http\Controllers\MembershipClaimController;
use App\Http\Controllers\MembershipEmailController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest:web')->group(function () {
    Route::get('/login', [AdminSessionController::class, 'create'])->name('login');
    Route::post('/login', [AdminSessionController::class, 'store'])
        ->middleware('throttle:workspace-login')->name('login.store');
});

Route::post('/account/returning-member', [MembershipClaimController::class, 'linkReturning'])->block()->middleware('throttle:5,1,returning')->name('account.return');

Route::post('/logout', [AdminSessionController::class, 'destroy'])
    ->middleware('auth:web')->name('logout');

Route::middleware('guest:web')->group(function () {
    Route::get('/account/sign-in', [AdminSessionController::class, 'create'])->name('account.login');
    Route::post('/account/sign-in', [AdminSessionController::class, 'store'])->middleware('throttle:workspace-login')->name('account.login.store');
});

Route::get('/account/invitations/{token}', [FieldOfficerInvitationController::class, 'show'])
    ->where('token', '[a-f0-9]{64}')->middleware(['signed', 'throttle:15,1'])->name('account.invitation.show');
Route::post('/account/invitations/{token}', [FieldOfficerInvitationController::class, 'accept'])
    ->where('token', '[a-f0-9]{64}')->middleware(['signed', 'throttle:5,1,invitation-accept'])->name('account.invitation.accept');

Route::prefix('/account/recovery')->controller(AccountRecoveryController::class)->group(function () {
    Route::get('/', 'show')->name('recovery.show');
    Route::get('/confirm/{token}', 'show')->where('token', '[a-f0-9]{64}')->name('recovery.finish');
    Route::post('/confirm/{token}', 'finish')->where('token', '[a-f0-9]{64}')->middleware('throttle:5,1,recovery-finish')->name('recovery.apply');
    Route::post('/cancelActivation', 'cancelActivation')->block()
        ->middleware('throttle:5,1,recovery-cancelActivation')->name('recovery.cancelActivation');
});
Route::get('/account/signup', [MembershipClaimController::class, 'create'])->block()->middleware('throttle:30,1')->name('account.signup');
Route::post('/account/signup', [MembershipClaimController::class, 'store'])->block()->middleware('throttle:member-activation')->name('account.signup.store');
Route::middleware('guest:web')->group(function () {
    Route::post('/account/signup/fishr', [MembershipClaimController::class, 'verifyFishR'])
        ->block()->middleware('throttle:member-otp-verify')->name('account.signup.fishr');
    Route::post('/account/signup/restart', [MembershipClaimController::class, 'restart'])
        ->block()->middleware('throttle:30,1,signup-restart')->name('account.signup.restart');
    Route::post('/account/signup/replacement/send', [MembershipEmailController::class, 'send'])->block()->middleware('throttle:10,1,mailbox-send-replacement')->name('account.replacement.send');
    Route::post('/account/signup/replacement/verify', [MembershipEmailController::class, 'verify'])->block()->middleware('throttle:30,1,mailbox-verify-replacement')->name('account.replacement.verify');
    Route::post('/account/signup/code', [MembershipClaimController::class, 'sendCode'])
        ->block(30)->middleware('throttle:member-otp-send')->name('account.signup.code.send');
    Route::post('/account/signup/verify', [MembershipClaimController::class, 'verifyCode'])
        ->block()->middleware('throttle:member-otp-verify')->name('account.signup.code.verify');
    Route::post('/account/signup/review', [MembershipClaimController::class, 'requestApproval'])
        ->block()->middleware('throttle:member-otp-send')->name('account.signup.manual');
});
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

Route::middleware('auth:web')->group(function () {
    Route::get('/account/security', [AccountSecurityController::class, 'edit'])->name('account.security');
    Route::post('/account/security/verify-email', [AccountSecurityController::class, 'sendVerification'])
        ->middleware('throttle:3,10,mailbox-send')->name('account.mailbox.send');
    Route::get('/account/security/verify-email/{proof}', [AccountSecurityController::class, 'showVerification'])
        ->where('proof', '[a-f0-9]{64}')->middleware(['signed:relative', 'throttle:15,1,mailbox-view'])->name('account.mailbox.show');
    Route::post('/account/security/verify-email/{proof}', [AccountSecurityController::class, 'verifyMailbox'])
        ->where('proof', '[a-f0-9]{64}')->middleware(['signed:relative', 'throttle:5,1,mailbox-verify'])->name('account.mailbox.verify');
    Route::post('/account/security/password', [AccountSecurityController::class, 'changePassword'])
        ->middleware('throttle:5,1,account-password-change')->name('account.password.change');
    Route::post('/account/security/email', [AccountSecurityController::class, 'requestEmailChange'])
        ->middleware('throttle:5,1,account-email-change')->name('account.email.request');
});
