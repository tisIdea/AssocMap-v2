<?php

namespace App\Services\ReportingPreview;

/** Review suggestions for records already scoped by the reporting service. */
final class FollowUps
{
    public static function rows(array $visits, array $issues, array $deliveries, array $performance, array $projects, string $asOf): array
    {
        $rows = [];
        foreach ($issues as $issue) {
            $project = $projects[$issue['project_id']]['project_name'] ?? null;
            $resolved = $issue['resolved_on'];
            $openAtCutoff = $resolved === null ? $issue['status'] === 'open' : $resolved > $asOf;
            if ($project === null || ! $openAtCutoff || ReportingDate::localDay($issue['submitted_at']) > $asOf
                || ! in_array($issue['severity'], ['high', 'critical'], true)) {
                continue;
            }

            $severity = ucfirst($issue['severity']);
            $rows[] = self::row($project, $issue['title'], "$severity severity issue open as of $asOf.",
                'Review the recorded corrective action and confirm the next step.', 'issues', ReportingDate::localDay($issue['submitted_at']), $issue['severity'] === 'critical' ? 1 : 2);
        }

        foreach ($visits as $visit) {
            $project = $projects[$visit['project_id']]['project_name'] ?? null;
            $due = $visit['follow_up_date'];
            if ($project === null || $visit['visit_date'] > $asOf || $due === null || $due >= $asOf) {
                continue;
            }

            // Visits record a follow-up date without a completion link.
            $rows[] = self::row($project, 'Verify visit follow-up', "The recorded follow-up date of $due has passed.",
                'Check whether follow-up took place and arrange a visit if needed.', 'visits', $visit['visit_date'], 3);
        }

        foreach ($deliveries as $delivery) {
            $balance = $delivery['remaining'];
            if ($balance === null || $balance <= 0) {
                continue;
            }

            $unit = $delivery['unit'];
            $rows[] = self::row($delivery['project'], $delivery['item'], "$balance $unit remain against the approved quantity.",
                'Confirm the outstanding quantity and request a delivery date.', 'deliveries', $delivery['recorded_on'] ?? null, 4);
        }

        foreach ($performance as $cycle) {
            $actual = $cycle['actual'];
            $expected = $cycle['expected'];
            if (($cycle['variance'] ?? null) === null || $cycle['final'] > $asOf || $actual === null || $expected === null || $expected <= 0 || $actual >= $expected) {
                continue;
            }

            $basis = isset($cycle['basis']) ? ' ('.$cycle['basis'].' weight)' : '';
            $rows[] = self::row($cycle['project'], 'Review harvest performance', "Finalized cycle harvested $actual kg against its original estimate of $expected kg$basis.",
                'Review cycle records and field observations for possible contributing factors.', 'production', $cycle['final'], 5);
        }

        // Stable, transparent rule order; this is not an optimized risk score.
        usort($rows, static fn (array $a, array $b): int => [$a['priority'], $a['date'] ?? '', $a['project'], $a['title']]
            <=> [$b['priority'], $b['date'] ?? '', $b['project'], $b['title']]);

        return $rows;
    }

    private static function row(string $project, string $title, string $reason, string $action, string $report, ?string $date, int $priority): array
    {
        return compact('project', 'title', 'reason', 'action', 'report', 'date', 'priority');
    }
}
