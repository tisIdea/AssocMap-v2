<?php

namespace App\Services;

use App\Models\Association;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class MembershipContactService
{
    public const COLUMNS = [
        'contact_number' => 'Contact number',
        'contact_email' => 'Contact email',
        'residential_address' => 'Residential address',
    ];

    public const LIMITS = ['contact_number' => 30, 'contact_email' => 254, 'residential_address' => 500];

    public const MESSAGES = [
        'contact_number.regex' => 'Enter a Philippine mobile or landline number starting with 0 or +63, including the area code for a landline.',
    ];

    public static function rules(): array
    {
        return [
            'contact_number' => [
                'nullable', 'string', 'max:'.self::LIMITS['contact_number'],
                'regex:/\A(?:0|\+63)[ -]?(?:9(?:[ -]?[0-9]){9}|[2-8](?:[ -]?[0-9]){8})\z/',
            ],
            'contact_email' => ['nullable', 'string', 'max:'.self::LIMITS['contact_email'], 'email:rfc', 'not_regex:/[\x00-\x1F\x7F]/'],
            'residential_address' => [
                'nullable', 'string', 'max:'.self::LIMITS['residential_address'],
                'encoding:UTF-8', 'not_regex:/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/',
            ],
        ];
    }

    public function update(User $actor, string $associationId, string $membershipId, array $contact): void
    {
        DB::transaction(function () use ($actor, $associationId, $membershipId, $contact) {
            $currentActor = User::query()->lockForUpdate()->find($actor->getKey());
            abort_unless($currentActor?->is_active && $currentActor->staff_role === 'system_admin', 403);

            $currentAssociation = Association::query()->whereNull('archived_at')->lockForUpdate()->findOrFail($associationId);
            $currentMembership = $currentAssociation->memberships()->lockForUpdate()->findOrFail($membershipId);
            $currentMembership->forceFill($contact)->save();
            if ($currentMembership->wasChanged()) {
                // Contact and demographic values are deliberately excluded from audit history.
                app(AuditRecorder::class)->record('membership.contact_updated', 'success', 'membership', (string) $currentMembership->id, authenticatedActor: $currentActor);
            }
        }, 3);
    }
}
