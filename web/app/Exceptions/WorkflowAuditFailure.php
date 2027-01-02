<?php

namespace App\Exceptions;

use App\Http\Middleware\DevelopmentPreview;
use App\Services\AuditRecorder;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use League\Flysystem\FilesystemException;
use PDOException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

// Records recognized workflow rejections after the business transaction has unwound.
final class WorkflowAuditFailure
{
    private const EVENTS = [
        'admin.audit-logs.index' => 'audit.viewed',
        'login.store' => 'auth.login',
        'account.login.store' => 'auth.login',
        'admin.audit-logs.export' => 'audit.exported',
        // Validation and throttle rejections count for both report formats.
        'admin.audit-logs.export.print' => 'audit.exported',
        'membership-applications.document' => 'membership.document_accessed',
        'admin.audit-logs.show' => 'audit.viewed',
        'admin.associations.store' => 'association.established',
        'admin.associations.description.update' => 'association.description_changed',
        'admin.associations.president.update' => 'association.officer_appointed',
        'admin.associations.members.update' => 'membership.contact_updated',
        'membership-applications.open' => 'membership.intake_changed',
        'public.application.store' => 'membership.application_submitted',
        'membership-applications.store' => 'membership.application_submitted',
        'membership-applications.verify' => 'membership.application_verified',
        'membership-applications.decide' => 'membership.application_decided',
        'account.signup.store' => 'membership.claim_requested',
        'admin.claims.approve' => 'membership.claim_approved',
        'account.claim.complete' => 'membership.claim_completed',
        'admin.projects.store' => 'project.registered',
        'admin.projects.approval.download' => 'project.approval_accessed',
        'admin.projects.photos.store' => 'project.photo_uploaded',
        'admin.projects.photos.visibility' => 'project.photo_visibility_changed',
        'projects.sites.store' => 'project.site_created',
        'projects.sites.update' => 'project.site_updated',
        'projects.sites.destroy' => 'project.site_archived',
        'admin.projects.close' => 'project.closed',
        // Route names classify rejected operations without retaining their submitted payloads.
        'admin.commodities.harvest-window' => 'operation.harvest_window_changed',
        'projects.production.target' => 'operation.production_target_changed',
        'admin.projects.harvests.store' => 'operation.harvest_saved',
        'admin.projects.harvests.sales.store' => 'operation.sale_saved',
        'member.meetings.schedule' => 'operation.meeting_scheduled',
        'member.meetings.attendance' => 'operation.meeting_attendance_recorded',
        'member.meetings.decide' => 'operation.meeting_decided',
        'member.meetings.qr.open' => 'operation.qr_attendance_opened',
        'member.meetings.qr.scan' => 'operation.qr_attendance_scan',
        'member.meetings.qr.confirm' => 'operation.qr_attendance_confirmed',
        'member.meetings.qr.summary' => 'operation.qr_attendance_closed',
        'public.tracking.qr' => 'operation.qr_attendance_issued',
        'member.training-attendance.store' => 'operation.training_attendance_recorded',
        'member.projects.issues.log' => 'operation.issue_logged',
        'member.projects.issues.review' => 'operation.issue_reviewed',
        'member.projects.issues.store' => 'operation.issue_reported',
        'field-officer.projects.deliveries.store' => 'operation.delivery_saved',
        'field-officer.projects.deliveries.update' => 'operation.delivery_saved',
        'field-officer.projects.trainings.store' => 'operation.training_saved',
        'field-officer.projects.trainings.update' => 'operation.training_saved',
        'field-officer.projects.trainings.attendance' => 'operation.training_attendance_recorded',
        'field-officer.projects.issues.investigate' => 'operation.issue_investigated',
        'field-officer.projects.issues.resolve' => 'operation.issue_resolved',
        'field-officer.projects.visits.store' => 'operation.visit_recorded',
        'field-officer.projects.harvests.store' => 'operation.harvest_saved',
        'field-officer.projects.harvests.sales.store' => 'operation.sale_saved',
        'projects.production.harvests' => 'operation.harvest_saved',
        'projects.production.harvests.update' => 'operation.harvest_saved',
        'projects.production.sales' => 'operation.sale_saved',
        'projects.production.sales.update' => 'operation.sale_saved',
        'projects.production.uses' => 'operation.harvest_use_saved',
        'projects.production.uses.update' => 'operation.harvest_use_saved',
    ];

    public static function report(Throwable $exception): ?bool
    {
        $event = self::EVENTS[request()->route()?->getName()] ?? null;
        if ($event === null) {
            return null;
        }
        for ($failure = $exception; $failure !== null; $failure = $failure->getPrevious()) {
            $category = match (true) {
                $failure instanceof PDOException => 'database',
                $failure instanceof FilesystemException => 'storage',
                default => null,
            };
            if ($category !== null) {
                // Do not retry a failing database or pass exception text and request data to logs.
                Log::warning('Audit workflow encountered an infrastructure failure.', [
                    'event' => $event,
                    'category' => $category,
                    'reference_id' => AssociationQueryFailure::requestId(request()),
                ]);

                return false;
            }
        }

        return null;
    }

    public static function render(Throwable $exception, Request $request): void
    {
        $event = self::EVENTS[$request->route()?->getName()] ?? null;
        if ($event === null || $request->attributes->get('admin_audit_denied')) {
            return;
        }
        // Simulated preview requests must never persist audit entries.
        if (DevelopmentPreview::enabled($request) && (in_array('development-preview', $request->route()->gatherMiddleware(), true)
            || $request->routeIs('public.application.store', 'membership-applications.store'))) {
            return;
        }

        $status = $exception instanceof HttpExceptionInterface ? $exception->getStatusCode() : null;
        $outcome = match (true) {
            $event === 'audit.exported' && $exception instanceof AuthenticationException => 'denied',
            in_array($status, [403, 404], true) => 'denied',
            $exception instanceof ValidationException, in_array($status, [422, 429, 503], true) => 'failed',
            // Track report generation failures, but do not attempt another write after a database error.
            $event === 'audit.exported' && ($status === null || $status >= 500)
                && ! self::hasDatabaseCause($exception) => 'failed',
            default => null,
        };
        if ($outcome !== null) {
            // Exception rendering happens after the workflow unwinds; never trust the attempted record ID or input.
            try {
                app(AuditRecorder::class)->record($event, $outcome);
            } catch (PDOException) {
                // Preserve the original rejection and alert without exposing database or applicant data.
                Log::warning('Workflow audit failure could not be stored.', ['event' => $event, 'outcome' => $outcome]);
            }
        }
    }

    private static function hasDatabaseCause(Throwable $exception): bool
    {
        for ($cause = $exception; $cause !== null; $cause = $cause->getPrevious()) {
            if ($cause instanceof PDOException) {
                return true;
            }
        }

        return false;
    }
}
