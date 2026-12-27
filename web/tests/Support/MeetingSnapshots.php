<?php

namespace Tests\Support;

use App\Services\AssociationMeetings;
use Illuminate\Support\Facades\DB;

trait MeetingSnapshots
{
    private function meetingSnapshot(string $id): array
    {
        $meeting = DB::table('association_meetings')->find($id);

        return ['attendance_snapshot' => app(AssociationMeetings::class)->attendanceSummary($meeting)['snapshot']];
    }
}
