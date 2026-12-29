<?php

namespace App\Http\Middleware;

use App\Services\AuditRecorder;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final class WorkflowAudit
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        if (! $request->hasSession() || DevelopmentPreview::enabled($request)) {
            return $response;
        }
        $status = $response->getStatusCode();
        $login = $request->routeIs('login.store', 'account.login.store');
        $denied = in_array($status, [401, 403, 404], true);
        $invalid = in_array($status, [409, 422], true) || ($response->isRedirect() && $request->session()->has('errors'));
        if ($request->isMethodSafe() && ! $request->routeIs('*.registration-reference.download', '*.approval.download', 'projects.approval-reviews.download', 'membership-applications.document', '*.evidence', '*.change-evidence', '*.workspace.audit-log', 'admin.audit-logs.*', '*.workspace.reports', '*.reports.export') && ! ($denied && $request->is('admin', 'admin/*'))) {
            return $response;
        }
        $actor = $request->user('web');
        $audit = app(AuditRecorder::class);
        if ($response->isSuccessful() && $request->isMethod('GET')) {
            [$event,$key] = match (true) {
                $request->routeIs('membership-applications.document') => ['membership.document_accessed', 'application'],
                $request->routeIs('*.registration-reference.download') => ['association.reference_accessed', 'association'],
                $request->routeIs('*.approval.download', 'projects.approval-reviews.download') => ['project.approval_accessed', 'project'],
                $request->routeIs('*.evidence', '*.change-evidence') => ['project.evidence_accessed', 'project'],
                default => [null, null],
            };
            if ($event) {
                $subject = $request->route($key);
                $audit->record($event, 'success', $key, is_object($subject) ? $subject->getKey() : $subject, actor: $actor);
            }
        } elseif (($denied || $invalid || $status === 429 || $status >= 500)
            && ($login || $request->routeIs('*.workspace.audit-log', 'admin.audit-logs.*', '*.workspace.reports', '*.reports.export')
             || ($denied && $request->is('admin', 'admin/*')) || (! $request->isMethodSafe() && $status !== 410 && $request->route()?->getName()))) {
            $event = match (true) {
                $login => 'auth.login',
                $request->routeIs('admin.audit-logs.export') => 'audit.exported',
                $request->routeIs('admin.audit-logs.show', 'admin.workspace.audit-log') => 'audit.viewed',
                $denied && $request->is('admin', 'admin/*') => 'access.admin_denied',
                $request->routeIs('*.workspace.reports') => 'report.generated',
                $request->routeIs('*.reports.export') => 'report.exported',
                default => 'workflow.rejected',
            };
            $reason = match (true) {
                $status === 429 => 'Rate limited',$login => 'Sign-in unsuccessful',$denied => 'Access denied',$invalid => 'Validation failed',default => 'Request rejected',
            };
            try {
                $audit->record($event, $denied ? 'denied' : 'failed', after: ['reason' => $reason, 'route' => $request->route()?->getName()], actor: $login ? null : $actor);
            } catch (Throwable) {
                Log::critical('Could not record a rejected workflow.', ['event' => $event]);
            }
        }

        return $response;
    }
}
