<?php

namespace App\Support;

use Closure;
use Illuminate\Support\Facades\Schema;

final class ProjectSchema
{
    public static function available(): bool
    {
        return self::remember(__FUNCTION__, fn (): bool => Schema::hasTable('projects'));
    }

    public static function lossReviewAvailable(): bool
    {
        return self::remember(__FUNCTION__, fn (): bool => Schema::hasColumn('project_issues', 'loss_state')
            && Schema::hasTable('project_production_cycles'));
    }

    public static function inventoryReviewAvailable(): bool
    {
        return self::remember(__FUNCTION__, fn (): bool => Schema::hasColumn('project_input_receipts', 'excess_status')
            && Schema::hasTable('project_audit_logs'));
    }

    public static function financeReviewAvailable(): bool
    {
        return self::remember(__FUNCTION__, fn (): bool => Schema::hasTable('project_finance_changes')
            && Schema::hasTable('project_harvest_uses') && Schema::hasTable('project_expenses')
            && Schema::hasTable('project_harvest_sales') && Schema::hasTable('project_audit_logs'));
    }

    public static function meetingsAvailable(): bool
    {
        return self::remember(__FUNCTION__, fn (): bool => Schema::hasTable('association_meetings')
            && Schema::hasTable('meeting_attendance'));
    }

    public static function visitSharingAvailable(): bool
    {
        return self::remember(__FUNCTION__, fn (): bool => Schema::hasTable('project_audit_logs'));
    }

    public static function trainingSchedulingAvailable(): bool
    {
        return self::remember(__FUNCTION__, fn (): bool => Schema::hasColumns('project_trainings', [
            'scheduled_on', 'scheduled_time', 'description', 'venue', 'status',
            'cancellation_reason', 'cancelled_by', 'cancelled_at',
        ]));
    }

    public static function membershipAttendanceAvailable(): bool
    {
        return self::meetingsAvailable()
            && self::remember(__FUNCTION__, fn (): bool => Schema::hasColumn('membership_applications', 'acceptance_method'));
    }

    private static function remember(string $capability, Closure $check): bool
    {
        $attributes = request()->attributes;
        $key = self::class.'.'.$capability;
        if (! $attributes->has($key)) {
            $attributes->set($key, $check());
        }

        return $attributes->get($key);
    }
}
