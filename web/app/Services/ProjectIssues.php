<?php

namespace App\Services;

use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use stdClass;

class ProjectIssues
{
    public function __construct(private AssociationWorkflowAccess $access, private AssociationAccountAccess $accounts) {}

    public function report(User $actor, Project $project, array $data): int
    {
        return $this->recordMemberIssue($actor, $project, $data, official: false);
    }

    public function log(User $actor, Project $project, array $data): int
    {
        return $this->recordMemberIssue($actor, $project, $data, official: true);
    }

    private function recordMemberIssue(User $actor, Project $project, array $data, bool $official): int
    {
        return DB::transaction(function () use ($actor, $project, $data, $official): int {
            $member = $this->access->lockActor($actor, null);
            $project = $this->access->lockProject($project);
            if ($official) {
                $this->access->requireOfficer($member, $project->association_id, 'secretary');
            } else {
                $this->access->requireMember($member, $project->association_id);
            }
            $this->access->requireOpenProject($project);

            $id = $official
                ? $this->createIssue($project, $member->id, $data)
                : DB::table('project_issue_reports')->insertGetId($data + ['project_id' => $project->id, 'reported_by' => $member->id]);
            // Keep issue narratives in their authorized workflow tables, outside the audit log.
            app(AuditRecorder::class)->record($official ? 'operation.issue_logged' : 'operation.issue_reported', 'success', $official ? 'project_issue' : 'project_issue_report', (string) $id, authenticatedActor: $member);

            return $id;
        }, 3);
    }

    public function review(User $actor, Project $project, string $reportId, array $data): void
    {
        DB::transaction(function () use ($actor, $project, $reportId, $data): void {
            $secretary = $this->access->lockActor($actor, null);
            $project = $this->access->lockProject($project);
            $this->access->requireOfficer($secretary, $project->association_id, 'secretary');
            $report = DB::table('project_issue_reports')->where('project_id', $project->id)
                ->where('id', $reportId)->lockForUpdate()->firstOrFail();
            $status = $data['status'];
            if ($this->isRepeatedReview($report, $data)) {
                return;
            }
            if ($report->status !== 'pending') {
                throw ValidationException::withMessages(['status' => 'This report has already been reviewed.']);
            }
            $this->access->requireOpenProject($project);

            $issue = match ($status) {
                'logged' => $this->createIssue($project, $report->reported_by, Arr::only((array) $report, ['title', 'description'])),
                'duplicate' => $this->official($project)->where('id', $data['issue_id'])->firstOrFail()->id,
                'dismissed' => null,
            };

            DB::table('project_issue_reports')->where('id', $report->id)->update([
                'status' => $status, 'issue_id' => $issue, 'reviewed_by' => $secretary->id,
                'reviewed_at' => now(), 'review_reason' => $data['review_reason'] ?? null,
            ]);
            app(AuditRecorder::class)->record('operation.issue_reviewed', 'success', 'project_issue_report', (string) $report->id, ['status' => $report->status], ['status' => $status], $secretary);
        }, 3);
    }

    private function isRepeatedReview(stdClass $report, array $data): bool
    {
        if ($report->status !== $data['status']) {
            return false;
        }

        return match ($report->status) {
            'duplicate' => $report->issue_id === (int) $data['issue_id'],
            'dismissed' => $report->review_reason === $data['review_reason'],
            default => true,
        };
    }

    public function investigate(User $actor, Project $project, string $issueId, array $data): void
    {
        DB::transaction(function () use ($actor, $project, $issueId, $data): void {
            $officer = $this->access->lockActor($actor, 'field_officer');
            $project = $this->access->lockProject($project);
            $this->access->requireStaffScope($officer, $project->association_id);
            $issue = $this->official($project)->where('id', $issueId)->lockForUpdate()->firstOrFail();
            if ($this->isRepeatedResolution($issue, $data)) {
                return;
            }
            $this->access->requireOpenProject($project);
            $changes = $this->investigationChanges($issue, $data, $officer);
            $this->official($project)->where('id', $issueId)->update($changes);
            $resolved = isset($data['resolution']);
            // Preserve the existing timestamp update while omitting duplicate investigation events.
            if ($resolved || $changes['corrective_action'] !== $issue->corrective_action || (string) $issue->investigated_by !== (string) $officer->id) {
                app(AuditRecorder::class)->record($resolved ? 'operation.issue_resolved' : 'operation.issue_investigated', 'success', 'project_issue', $issueId, ['resolved' => false], ['resolved' => $resolved], $officer);
            }
        }, 3);
    }

    private function isRepeatedResolution(stdClass $issue, array $data): bool
    {
        if ($issue->resolved_at === null) {
            return false;
        }

        $sameResolution = ($data['resolution'] ?? null) === $issue->resolution;
        $sameAction = ($data['corrective_action'] ?? $issue->corrective_action) === $issue->corrective_action;

        return $sameResolution && $sameAction;
    }

    private function investigationChanges(stdClass $issue, array $data, User $officer): array
    {
        if ($issue->resolved_at !== null) {
            throw ValidationException::withMessages(['issue' => 'The issue has already been resolved.']);
        }
        $action = $data['corrective_action'] ?? $issue->corrective_action;
        if ($action === null) {
            throw ValidationException::withMessages(['corrective_action' => 'Document the corrective action before resolving the issue.']);
        }

        $audit = ['corrective_action' => $action, 'investigated_by' => $officer->id, 'investigated_at' => now()];
        if (isset($data['resolution'])) {
            $audit += ['resolution' => $data['resolution'], 'resolved_by' => $officer->id, 'resolved_at' => now()];
        }

        return $audit;
    }

    public function workspace(User $actor, Project $project): array
    {
        return DB::transaction(function () use ($actor, $project): array {
            $viewer = $this->access->lockActor($actor, 'system_admin', 'field_officer', null);
            $project = $this->access->lockProject($project);
            if ($viewer->staff_role !== null) {
                $this->access->requireStaffScope($viewer, $project->association_id);
            } else {
                $this->access->requireMember($viewer, $project->association_id);
            }

            $secretary = $viewer->staff_role === null
                && $this->accounts->canActAs($viewer, $project->association_id, 'secretary');
            $reports = DB::table('project_issue_reports as report')->where('report.project_id', $project->id)
                ->leftJoin('project_issues as issue', 'issue.id', '=', 'report.issue_id');
            $reportFields = ['report.*', 'issue.resolved_at as issue_resolved_at'];
            if ($viewer->staff_role !== 'system_admin' && ! $secretary) {
                $reports->where('report.reported_by', $viewer->id)
                    ->selectRaw("CASE WHEN report.status = 'dismissed' THEN report.review_reason END as review_reason");
                $reportFields = ['report.id', 'report.project_id', 'report.title', 'report.description', 'report.status',
                    'report.issue_id', 'report.created_at', 'issue.resolved_at as issue_resolved_at'];
                $reports->addSelect($reportFields);
            }

            return [
                'project' => $project, 'secretary' => $secretary, 'role' => $viewer->staff_role,
                'issues' => $viewer->staff_role !== null || $secretary
                    ? $this->official($project)->orderByDesc('id')->paginate(25, ['*'], 'issues_page') : null,
                'reports' => $viewer->staff_role !== 'field_officer'
                    ? $reports->orderByDesc('report.id')->paginate(25, $reportFields, 'reports_page') : null,
            ];
        }, 3);
    }

    private function createIssue(Project $project, int $reporter, array $data): int
    {
        return DB::table('project_issues')->insertGetId($data + ['project_id' => $project->id, 'reported_by' => $reporter]);
    }

    private function official(Project $project): Builder
    {
        return DB::table('project_issues')->where('project_id', $project->id);
    }
}
