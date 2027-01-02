<?php

namespace App\Services;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use stdClass;

final class QrAttendance
{
    public function authorizeTracking(stdClass $application, string $session): string
    {
        $id = (string) Str::uuid7();
        DB::table('attendance_tracking_grants')->insert([
            'id' => $id, 'application_id' => $application->id,
            'credential_digest' => hash('sha256', $application->tracking_access_hash),
            'session_digest' => hash('sha256', $session),
            'expires_at' => $this->timestamp(now()->addHours(2)),
            'idle_until' => $this->timestamp(now()->addMinutes(30)),
        ]);

        return $id;
    }

    public function revoke(?string $grant, string $session): void
    {
        if ($grant) {
            DB::table('attendance_tracking_grants')->where('id', $grant)
                ->where('session_digest', hash('sha256', $session))->update(['revoked_at' => $this->timestamp(now())]);
        }
    }

    public function meetings(string $grant, string $session): array
    {
        $application = $this->trackingApplication($grant, $session);
        $cutoff = $application->decided_at ?? $this->timestamp(now());
        $meetings = DB::table('association_meetings')->where('association_id', $application->association_id)
            ->where('qualifies_for_membership', true)->where('starts_at', '>', $application->consented_at)
            ->when($application->decided_at, fn ($query) => $query->where('starts_at', '<=', $cutoff))
            ->orderByDesc('starts_at')->limit(100)->get();
        $rows = DB::table('qr_attendance_sessions as session')->leftJoin('qr_attendance_roster as roster', function ($join) use ($application) {
            $join->on('roster.session_id', '=', 'session.id')->where('roster.application_id', $application->id);
        })->whereIn('session.meeting_id', $meetings->pluck('id'))->get(['session.meeting_id', 'session.closed_at', 'session.closes_at', 'roster.id as roster_id', 'roster.checked_in_at'])->keyBy('meeting_id');
        $history = DB::table('meeting_attendance')->where('application_id', $application->id)->whereIn('meeting_id', $meetings->pluck('id'))->get()->keyBy('meeting_id');
        $streak = 0;
        $counting = true;
        $notices = [];
        foreach ($meetings as $meeting) {
            $row = $rows->get($meeting->id);
            $old = $history->get($meeting->id);
            $started = CarbonImmutable::parse($meeting->starts_at)->lte(now());
            $present = $row?->closed_at ? (bool) $row->checked_in_at : ($old ? (bool) ($old->present ?? true) : false);
            $open = $row?->roster_id && ! $row->closed_at && $this->future($row->closes_at)
                && $meeting->status === 'scheduled' && $this->activeApplicant($application) && $started;
            if ($started && $meeting->status !== 'cancelled' && $counting) {
                $submitted = $row?->closed_at ?? ($meeting->attendance_submitted_at ?? null);
                if ($meeting->status === 'finalized' && $present && $meeting->finalized_at && CarbonImmutable::parse($meeting->finalized_at)->lte(CarbonImmutable::parse($cutoff))
                    && (! $submitted || CarbonImmutable::parse($submitted)->lte(CarbonImmutable::parse($cutoff)))) {
                    $streak++;
                } else {
                    $counting = false;
                }
            }
            $notices[] = [
                'id' => (string) $meeting->id, 'title' => $meeting->title, 'location' => $meeting->location,
                'starts_at' => CarbonImmutable::parse($meeting->starts_at)->toIso8601String(),
                'status' => $meeting->status, 'open' => (bool) $open && ! $row?->checked_in_at,
                'checked_in_at' => $row?->checked_in_at ? CarbonImmutable::parse($row->checked_in_at)->toIso8601String() : null, 'closed' => (bool) $row?->closed_at,
                'present' => $row?->closed_at || $meeting->status === 'finalized' ? $present : null,
            ];
        }

        return ['meetings' => $notices, 'attendance_streak' => $streak];
    }

    public function open(User $actor, string $association, string $meeting): void
    {
        DB::transaction(function () use ($actor, $association, $meeting): void {
            $this->secretary($actor, $association);
            $record = $this->meeting($association, $meeting);
            $starts = CarbonImmutable::parse($record->starts_at)->tz('Asia/Manila');
            $deadline = $starts->startOfDay()->addDay();
            $this->require($record->qualifies_for_membership && $record->status === 'scheduled' && $starts->lte(now()) && $deadline->gt(now()), 'Attendance is unavailable for this meeting.');
            $this->require(! DB::table('meeting_attendance')->where('meeting_id', $meeting)->exists() && ! ($record->attendance_submitted_at ?? null), 'Attendance is already recorded.');
            $existing = DB::table('qr_attendance_sessions')->where('meeting_id', $meeting)->first();
            if ($existing) {
                $this->require(! $existing->closed_at, 'Attendance has already been closed.');

                return;
            }
            $id = (string) Str::uuid7();
            DB::table('qr_attendance_sessions')->insert([
                'id' => $id, 'association_id' => $association, 'meeting_id' => $meeting, 'opened_by' => $actor->id,
                'opened_at' => $this->timestamp(now()), 'closes_at' => $this->timestamp($deadline),
            ]);
            $eligible = DB::table('membership_applications')->where('association_id', $association)
                ->where('consented_at', '<', $record->starts_at)->where(function ($query) use ($record) {
                    $query->whereIn('status', ['submitted', 'verified'])->orWhere('decided_at', '>', $record->starts_at);
                })->pluck('id');
            foreach ($eligible as $application) {
                DB::table('qr_attendance_roster')->insert(['id' => (string) Str::uuid7(), 'session_id' => $id, 'association_id' => $association, 'application_id' => $application]);
            }
            $this->audit('operation.qr_attendance_opened', $record, $actor);
        }, 3);
    }

    public function issue(string $grant, string $browserSession, string $meeting): array
    {
        return DB::transaction(function () use ($grant, $browserSession, $meeting): array {
            $application = $this->trackingApplication($grant, $browserSession, touch: false);
            $limit = 'qr-issue:'.$grant.':'.$application->id;
            abort_if(RateLimiter::tooManyAttempts($limit, 6), 429, 'Too many QR requests. Try again shortly.');
            RateLimiter::hit($limit, 60);
            $record = $this->meeting((string) $application->association_id, $meeting);
            $session = $this->openSession($record);
            $row = $this->roster($session->id, (string) $application->id);
            $this->require($this->activeApplicant($application), 'This application is not eligible for attendance.');
            if ($row->checked_in_at) {
                return ['checked_in_at' => CarbonImmutable::parse($row->checked_in_at)->toIso8601String()];
            }
            $this->trackingApplication($grant, $browserSession, true);
            $token = bin2hex(random_bytes(32));
            DB::table('qr_attendance_roster')->where('id', $row->id)->update([
                'grant_id' => $grant, 'token_digest' => hash('sha256', $token), 'token_expires_at' => $this->timestamp(now()->addSeconds(30)),
            ]);

            return ['token' => $token, 'expires_at' => now()->addSeconds(30)->toIso8601String()];
        }, 3);
    }

    public function scan(User $actor, string $browserSession, string $association, string $meeting, string $token): array
    {
        return DB::transaction(function () use ($actor, $browserSession, $association, $meeting, $token): array {
            $this->secretary($actor, $association);
            $record = $this->meeting($association, $meeting);
            $session = $this->openSession($record);
            $digest = hash('sha256', $token);
            $row = DB::table('qr_attendance_roster')->where('session_id', $session->id)->where(function ($query) use ($digest) {
                $query->where('token_digest', $digest)->orWhere('reserved_token_digest', $digest);
            })->lockForUpdate()->first();
            if ($row?->checked_in_at && hash_equals($row->reserved_token_digest ?? '', $digest)) {
                return ['checked_in_at' => CarbonImmutable::parse($row->checked_in_at)->toIso8601String()];
            }
            $this->require($row && hash_equals($row->token_digest ?? '', $digest) && $this->future($row->token_expires_at), 'QR expired or invalid. Scan the current code.');
            $application = $this->trackingApplication($row->grant_id, null, true);
            $this->require((string) $application->id === (string) $row->application_id && $this->activeApplicant($application), 'This code is not eligible.');
            if ($row->checked_in_at) {
                return ['checked_in_at' => CarbonImmutable::parse($row->checked_in_at)->toIso8601String()];
            }
            $this->require(! $row->receipt_digest || ! $this->future($row->receipt_expires_at), 'A confirmation is already pending.');
            $receipt = bin2hex(random_bytes(32));
            DB::table('qr_attendance_roster')->where('id', $row->id)->update([
                'token_digest' => null, 'reserved_token_digest' => $digest, 'receipt_digest' => hash('sha256', $receipt), 'receipt_grant_id' => $row->grant_id,
                'scanned_by' => $actor->id, 'secretary_session_digest' => hash('sha256', $browserSession),
                'receipt_expires_at' => $this->timestamp(now()->addSeconds(30)),
            ]);

            return ['name' => trim($application->first_name.' '.$application->last_name), 'receipt' => $receipt, 'expires_at' => now()->addSeconds(30)->toIso8601String()];
        }, 3);
    }

    public function confirm(User $actor, string $browserSession, string $association, string $meeting, string $receipt, bool $cancel = false): array
    {
        return DB::transaction(function () use ($actor, $browserSession, $association, $meeting, $receipt, $cancel): array {
            $this->secretary($actor, $association);
            $record = $this->meeting($association, $meeting);
            $session = $this->session($record);
            $row = DB::table('qr_attendance_roster')->where('session_id', $session->id)->where('receipt_digest', hash('sha256', $receipt))->lockForUpdate()->first();
            $this->require($row && (string) $row->scanned_by === (string) $actor->id && hash_equals($row->secretary_session_digest, hash('sha256', $browserSession)), 'Confirmation is invalid.');
            if ($row->checked_in_at) {
                return ['checked_in_at' => CarbonImmutable::parse($row->checked_in_at)->toIso8601String()];
            }
            if ($cancel) {
                DB::table('qr_attendance_roster')->where('id', $row->id)->update(['receipt_digest' => null, 'receipt_expires_at' => null]);

                return ['cancelled' => true];
            }
            $this->openSession($record);
            $this->require($this->future($row->receipt_expires_at), 'Confirmation expired. Scan the current code again.');
            $application = $this->trackingApplication($row->receipt_grant_id, null, true);
            $this->require((string) $application->id === (string) $row->application_id && $this->activeApplicant($application), 'Application is no longer eligible.');
            $time = $this->timestamp(now());
            DB::table('qr_attendance_roster')->where('id', $row->id)->update(['checked_in_at' => $time, 'token_digest' => null]);
            $this->audit('operation.qr_attendance_confirmed', $record, $actor);

            return ['name' => trim($application->first_name.' '.$application->last_name), 'checked_in_at' => CarbonImmutable::parse($time)->toIso8601String()];
        }, 3);
    }

    public function summary(User $actor, string $association, string $meeting, ?string $version = null): array
    {
        return DB::transaction(function () use ($actor, $association, $meeting, $version): array {
            $this->secretary($actor, $association);
            $record = $this->meeting($association, $meeting);
            $session = $this->session($record);
            $rows = DB::table('qr_attendance_roster as roster')->join('membership_applications as app', 'app.id', '=', 'roster.application_id')
                ->where('roster.session_id', $session->id)->orderBy('roster.id')->get(['roster.application_id', 'roster.checked_in_at', 'roster.scanned_by', 'app.first_name', 'app.last_name']);
            $fingerprint = hash('sha256', json_encode($rows->all(), JSON_THROW_ON_ERROR));
            $applicants = $rows->map(fn ($row) => [
                'first_name' => $row->first_name,
                'last_name' => $row->last_name,
                'checked_in_at' => $row->checked_in_at ? CarbonImmutable::parse($row->checked_in_at)->toIso8601String() : null,
            ]);
            $result = ['version' => $fingerprint, 'closed' => (bool) $session->closed_at, 'present' => $rows->whereNotNull('checked_in_at')->count(), 'absent' => $rows->whereNull('checked_in_at')->count(), 'applicants' => $applicants];
            if ($version === null || $session->closed_at) {
                return $result;
            }
            $this->require($record->status === 'scheduled' && hash_equals($fingerprint, $version), 'Attendance changed. Review the updated summary.');
            $explicitPresence = Schema::hasColumn('meeting_attendance', 'present');
            $uuid = Schema::getColumnType('meeting_attendance', 'id') === 'uuid';
            foreach ($rows as $row) {
                // The hosted development schema represents presence by row existence. The QR roster retains absent results.
                if (! $explicitPresence && ! $row->checked_in_at) {
                    continue;
                }
                $data = ['association_id' => $association, 'meeting_id' => $meeting, 'membership_id' => null, 'application_id' => $row->application_id,
                    'recorded_by' => $row->checked_in_at ? $row->scanned_by : $actor->id, 'created_at' => $row->checked_in_at ?? $this->timestamp(now())];
                if ($explicitPresence) {
                    $data['present'] = (bool) $row->checked_in_at;
                }
                if ($uuid) {
                    $data['id'] = (string) Str::uuid7();
                }
                DB::table('meeting_attendance')->insert($data);
            }
            $time = $this->timestamp(now());
            DB::table('qr_attendance_sessions')->where('id', $session->id)->update(['closed_at' => $time, 'closed_by' => $actor->id]);
            DB::table('qr_attendance_roster')->where('session_id', $session->id)->update(['token_digest' => null]);
            if (Schema::hasColumn('association_meetings', 'attendance_submitted_at')) {
                DB::table('association_meetings')->where('id', $meeting)->update(['attendance_submitted_at' => $time, 'attendance_submitted_by' => $actor->id]);
            }
            $this->audit('operation.qr_attendance_closed', $record, $actor);
            $result['closed'] = true;

            return $result;
        }, 3);
    }

    private function trackingApplication(string $grant, ?string $browserSession, bool $lock = false, bool $touch = true): stdClass
    {
        $query = DB::table('attendance_tracking_grants')->where('id', $grant);
        $entry = ($lock ? $query->lockForUpdate() : $query)->first();
        abort_unless($entry && ! $entry->revoked_at && $this->future($entry->expires_at) && $this->future($entry->idle_until)
            && ($browserSession === null || hash_equals($entry->session_digest, hash('sha256', $browserSession))), 403, 'Enter your private tracking number again.');
        $application = DB::table('membership_applications')->where('id', $entry->application_id)->first();
        abort_unless($application && $application->tracking_access_hash && hash_equals($entry->credential_digest, hash('sha256', $application->tracking_access_hash)), 403);
        if ($browserSession !== null && $touch) {
            DB::table('attendance_tracking_grants')->where('id', $grant)->update(['idle_until' => $this->timestamp(now()->addMinutes(30))]);
        }

        return $application;
    }

    private function secretary(User $actor, string $association): void
    {
        $user = User::query()->whereKey($actor->id)->sharedLock()->first();
        abort_unless($user, 403);
        abort_unless(DB::table('associations')->where('id', $association)->whereNull('archived_at')->lockForUpdate()->first(), 404);
        abort_unless(app(AssociationAccountAccess::class)->canActAs($user, $association, 'secretary'), 403);
    }

    private function meeting(string $association, string $meeting): stdClass
    {
        return DB::table('association_meetings')->where('association_id', $association)->where('id', $meeting)->lockForUpdate()->firstOrFail();
    }

    private function session(stdClass $meeting): stdClass
    {
        return DB::table('qr_attendance_sessions')->where('meeting_id', $meeting->id)->lockForUpdate()->firstOrFail();
    }

    private function openSession(stdClass $meeting): stdClass
    {
        $session = $this->session($meeting);
        $start = CarbonImmutable::parse($meeting->starts_at)->tz('Asia/Manila');
        $this->require($meeting->qualifies_for_membership && $meeting->status === 'scheduled' && ! $session->closed_at && $this->future($session->closes_at)
            && $start->lte(now()) && $start->toDateString() === now('Asia/Manila')->toDateString(), 'QR attendance is closed.');

        return $session;
    }

    private function roster(string $session, string $application): stdClass
    {
        $row = DB::table('qr_attendance_roster')->where('session_id', $session)->where('application_id', $application)->lockForUpdate()->first();
        $this->require((bool) $row, 'This application is not eligible for attendance.');

        return $row;
    }

    private function activeApplicant(stdClass $application): bool
    {
        return in_array($application->status, ['submitted', 'verified'], true) && ! $application->decided_at;
    }

    private function future(?string $time): bool
    {
        return $time !== null && CarbonImmutable::parse($time)->gt(now());
    }

    private function timestamp(\DateTimeInterface $time): string
    {
        return AssociationMeetings::databaseInstant($time);
    }

    private function require(bool $condition, string $message): void
    {
        if (! $condition) {
            throw ValidationException::withMessages(['attendance' => $message]);
        }
    }

    private function audit(string $event, stdClass $meeting, User $actor): void
    {
        app(AuditRecorder::class)->record($event, 'success', 'association_meeting', (string) $meeting->id, authenticatedActor: $actor);
    }
}
