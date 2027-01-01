<?php

namespace App\Services;

use App\Jobs\SendAccountMail;
use App\Models\MembershipApplication;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use stdClass;

final class ApplicantNotifications
{
    public function decision(MembershipApplication $application, string $status): void
    {
        if (! $application->contact_email) {
            return;
        }

        [$subject, $message] = match ($status) {
            'verified' => ['Membership application verified', 'Your Field Officer verified your application. Check your attendance and upcoming meetings.'],
            'returned' => ['Your membership application needs corrections', 'Verify your email in Manage Application to view the requested corrections and resubmit. Your attendance is preserved.'],
            'declined' => ['Membership application declined', 'This application is closed. Contact the association if you have questions.'],
            'approved' => ['Membership application approved', 'You can now activate your Association Account or link an existing account.'],
        };
        $this->send($application->contact_email, $subject, $message);
    }

    public function meeting(string $meetingId): void
    {
        $meeting = DB::table('association_meetings')->where('id', $meetingId)->firstOrFail();
        if ($meeting->status === 'scheduled' && ! CarbonImmutable::parse($meeting->starts_at)->isFuture()) {
            return;
        }

        $association = DB::table('associations')->where('id', $meeting->association_id)->value('name');
        DB::table('membership_applications')->where('association_id', $meeting->association_id)
            ->whereIn('status', ['submitted', 'verified', 'returned'])
            ->whereRaw('coalesce(submitted_at, consented_at) < ?', [$meeting->starts_at])
            ->whereNotNull('contact_email')->select(['id', 'contact_email'])
            ->chunkById(100, function ($applicants) use ($meeting, $association) {
                foreach ($applicants as $applicant) {
                    $this->meetingMessage($applicant->contact_email, $association, $meeting);
                }
            });
    }

    public function upcoming(string $associationId, string $association, string $email, string $submitted): void
    {
        $meetings = DB::table('association_meetings')->where('association_id', $associationId)
            ->where('status', 'scheduled')->where('starts_at', '>', $submitted)
            ->orderBy('starts_at')->orderBy('id')->get();
        foreach ($meetings as $meeting) {
            $this->meetingMessage($email, $association, $meeting);
        }
    }

    private function meetingMessage(string $email, string $association, stdClass $meeting): void
    {
        $cancelled = $meeting->status === 'cancelled';
        $when = CarbonImmutable::parse($meeting->starts_at)->setTimezone('Asia/Manila')->format('l, F j, Y \a\t g:i A');
        $venue = Str::squish($meeting->location ?? '') ?: 'Contact the association for the venue.';
        $qualification = $meeting->qualifies_for_membership
            ? 'Attendance counts toward membership eligibility.'
            : 'This meeting does not count toward membership eligibility.';
        $action = $cancelled ? 'This meeting is cancelled. It will not affect your attendance.' : $qualification;
        $this->send($email, $cancelled ? 'Association meeting cancelled' : 'Upcoming association meeting',
            implode("\n", [Str::squish($association), Str::squish($meeting->title), $when.' (Philippine time)', $venue, '', $action]));
    }

    private function send(string $email, string $subject, string $message): void
    {
        SendAccountMail::deliver($email, $subject, $message."\n\nTrack your application using your private tracking number.",
            SendAccountMail::linkTo('public.application.tracking', []));
    }
}
