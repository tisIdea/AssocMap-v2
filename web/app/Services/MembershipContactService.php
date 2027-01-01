<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

class MembershipContactService
{
    public function __construct(private AssociationWorkflowAccess $access) {}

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
            $currentActor = $this->access->lockActor($actor, 'system_admin', 'field_officer');
            $currentAssociation = $this->access->lockAssociation($associationId, exclusive: true);
            $this->access->lockStaffAssignment($currentActor, $currentAssociation->id);
            $currentMembership = $currentAssociation->memberships()->lockForUpdate()->findOrFail($membershipId);
            abort_if($currentMembership->archived_on !== null, 403);
            $oldEmail = $currentMembership->contact_email;
            if (array_key_exists('contact_email', $contact) && $contact['contact_email'] !== $oldEmail) {
                app(MembershipEligibility::class)->lockWrites();
            }
            $currentMembership->forceFill($contact)->save();
            if ($currentMembership->wasChanged(array_keys($contact))) {
                app(AuditRecorder::class)->record('membership.contact_updated', 'success', 'membership', $membershipId, actor: $currentActor);
            }
            if ($oldEmail !== $currentMembership->contact_email) {
                app(AccountAudit::class)->record('roster_email_corrected', $currentMembership->user_id, [
                    'actor_id' => $currentActor->id, 'membership_id' => $currentMembership->id,
                    'old_email' => AccountAudit::maskEmail($oldEmail),
                    'new_email' => AccountAudit::maskEmail($currentMembership->contact_email),
                ]);
            }
        }, 3);
    }
}
