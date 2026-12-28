<?php

namespace Tests\Unit;

use App\Services\ReportingPreview\FollowUps;
use PHPUnit\Framework\TestCase;

final class ReportingPreviewFollowUpsTest extends TestCase
{
    public function test_follow_up_uses_manila_calendar_date_for_offset_timestamps(): void
    {
        $issue = ['project_id' => 'p', 'title' => 'Issue', 'severity' => 'high', 'status' => 'open',
            'submitted_at' => '2026-01-01T23:30:00Z', 'resolved_on' => null];
        $projects = ['p' => ['project_name' => 'Project']];
        $this->assertSame([], FollowUps::rows([], [$issue], [], [], $projects, '2026-01-01'));
        $rows = FollowUps::rows([], [$issue], [], [], $projects, '2026-01-02');
        $this->assertSame('2026-01-02', $rows[0]['date']);
    }
    public function test_actions_use_recorded_evidence_in_priority_order(): void
    {
        $projects = ['p1' => ['project_name' => 'Cage project']];
        $visits = [['project_id' => 'p1', 'visit_date' => '2026-04-01', 'follow_up_date' => '2026-04-19']];
        $issues = [['project_id' => 'p1', 'title' => 'Damaged cage', 'severity' => 'high', 'status' => 'open', 'submitted_at' => '2026-04-19 15:00:00', 'resolved_on' => null]];
        $deliveries = [['project' => 'Cage project', 'item' => 'Feed', 'remaining' => 150, 'unit' => 'kg']];
        $performance = [['project' => 'Cage project', 'final' => '2026-04-12', 'expected' => 400, 'actual' => 360, 'variance' => -40]];

        $rows = FollowUps::rows($visits, $issues, $deliveries, $performance, $projects, '2026-04-20');

        $this->assertSame(['issues', 'visits', 'deliveries', 'production'], array_column($rows, 'report'));
        $this->assertSame([2, 3, 4, 5], array_column($rows, 'priority'));
        $this->assertStringContainsString('2026-04-19', $rows[1]['reason']);
        $this->assertStringContainsString('150 kg', $rows[2]['reason']);
        $this->assertStringNotContainsString('overdue', $rows[2]['reason']);
        $this->assertStringContainsString('360 kg', $rows[3]['reason']);
    }

    public function test_unknown_comparability_does_not_create_performance_follow_up(): void
    {
        $performance = [['project' => 'Cage project', 'final' => '2026-04-12', 'expected' => 400, 'actual' => 360, 'variance' => null]];
        $this->assertSame([], FollowUps::rows([], [], [], $performance, [], '2026-04-20'));
    }

    public function test_critical_issues_rank_before_high_severity_regardless_of_input_order(): void
    {
        $projects = ['p' => ['project_name' => 'Project']];
        $base = ['project_id' => 'p', 'status' => 'open', 'submitted_at' => '2026-04-01', 'resolved_on' => null];
        $issues = [
            $base + ['title' => 'High issue', 'severity' => 'high'],
            $base + ['title' => 'Critical issue', 'severity' => 'critical'],
        ];
        $rows = FollowUps::rows([], $issues, [], [], $projects, '2026-04-20');
        $this->assertSame(['Critical issue', 'High issue'], array_column($rows, 'title'));
        $this->assertSame([1, 2], array_column($rows, 'priority'));
    }

    public function test_resolved_future_and_unsubstantiated_items_do_not_generate_actions(): void
    {
        $projects = ['p1' => ['project_name' => 'Cage project']];
        $visit = ['project_id' => 'p1', 'visit_date' => '2026-04-01', 'follow_up_date' => '2026-04-20'];
        $issue = ['project_id' => 'p1', 'title' => 'Cage damage', 'severity' => 'high', 'status' => 'resolved', 'submitted_at' => '2026-04-01', 'resolved_on' => '2026-04-20'];
        $delivered = ['project' => 'Cage project', 'item' => 'Feed', 'remaining' => 0, 'unit' => 'kg'];
        $performance = ['project' => 'Cage project', 'final' => '2026-04-12', 'expected' => null, 'actual' => 360];

        $this->assertSame([], FollowUps::rows(
            [$visit, ['project_id' => 'unknown'] + $visit],
            [$issue, ['status' => 'open', 'resolved_on' => null, 'submitted_at' => '2026-04-21'] + $issue,
                ['status' => 'open', 'resolved_on' => null, 'severity' => 'medium'] + $issue],
            [$delivered], [$performance], $projects, '2026-04-20',
        ));
    }
}
