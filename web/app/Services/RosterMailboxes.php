<?php

namespace App\Services;

use App\Models\Membership;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class RosterMailboxes
{
    public static function normalize(?string $address): string
    {
        return Str::lower(trim($address ?? ''));
    }

    public static function conflicts(Membership $member, ?string $address): bool
    {
        $email = self::normalize($address);

        return $email !== '' && self::inUse([$email], $member) !== [];
    }

    public static function flagPreview(array $rows): array
    {
        $emails = array_map(fn (array $row) => self::normalize($row['data']['contact_email'] ?? null), $rows);
        $counts = array_count_values(array_filter($emails));
        $used = self::inUse(array_keys($counts));
        foreach ($emails as $index => $email) {
            $rows[$index]['email_warning'] = ($counts[$email] ?? 0) > 1 || isset($used[$email]);
        }

        return $rows;
    }

    /** Match the whole preview without disclosing any other record. */
    private static function inUse(array $emails, ?Membership $except = null): array
    {
        if ($emails === []) {
            return [];
        }

        $members = Membership::query()->currentOn(now('Asia/Manila')->toDateString())
            ->when($except, fn ($query) => $query->whereKeyNot($except->id))
            ->whereIn(DB::raw('LOWER(TRIM(contact_email))'), $emails)
            ->selectRaw('LOWER(TRIM(contact_email)) AS mailbox');
        $users = User::query()->when($except?->user_id, fn ($query, $id) => $query->whereKeyNot($id))
            ->whereIn(DB::raw('LOWER(TRIM(email))'), $emails)
            ->selectRaw('LOWER(TRIM(email)) AS mailbox');

        return array_fill_keys($members->toBase()->union($users->toBase())->pluck('mailbox')->all(), true);
    }
}
