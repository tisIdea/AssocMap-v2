<?php

namespace App\Services;

use App\Jobs\SendAccountMail;
use App\Mail\AccountMessage;
use App\Models\MembershipApplication;
use App\Support\PublicApplicationRequirements as Requirements;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ApplicantActions
{
    public function emailReceipt(string $email, string $association, #[\SensitiveParameter] string $number, ?string $submitted = null): void
    {
        $message = new AccountMessage(
            $submitted ? 'AssocMap | Membership Application Received' : 'AssocMap | Replacement Tracking Number',
            $submitted ? 'Your membership application has been successfully submitted.'
                : 'Your tracking number has been replaced. Your previous number no longer works.',
            SendAccountMail::linkTo('public.application.tracking', []),
            'Track My Application',
            compact('association', 'number', 'submitted'),
        );
        SendAccountMail::deliverMessage($email, $message, sensitive: true);
    }

    public function context(MembershipApplication $record): array
    {
        return ['id' => $record->id, 'association' => $record->association_id, 'revision' => $record->revision,
            'status' => $record->status, 'receipt' => $record->tracking_access_hash,
            'mailbox' => hash('sha256', (string) $record->contact_email),
            'version' => (string) Str::uuid(), 'expires' => now()->addMinutes(10)->timestamp];
    }

    public function available(MembershipApplication $record): array
    {
        if ($record->decided_at || ! $record->contact_email || ! in_array($record->status, ['submitted', 'verified', 'returned'], true)) {
            return [];
        }

        return $record->status === 'returned' ? ['correct', 'withdraw'] : ['withdraw'];
    }

    public function challenge(array $data, array $context = []): array
    {
        if (isset($data['action'])) {
            $record = $this->authorized($context, $data['context']);
            abort_unless(in_array($data['action'], $this->available($record), true), 403);

            return $this->issue($record, $data['action']);
        }

        $record = MembershipApplication::query()->where('contact_email', Str::lower($data['email']))
            ->where('birth_date', $data['birth_date'])->whereRaw('lower(last_name)=?', [mb_strtolower($data['last_name'])])
            ->when(filled($data['association'] ?? null), fn ($q) => $q->whereIn('association_id',
                DB::table('associations')->select('id')->whereRaw('lower(name)=?', [mb_strtolower($data['association'])])))
            ->whereNotNull('tracking_number')->orderByDesc('submitted_at')->orderByDesc('id')->first();

        return $this->issue($record, 'receipt');
    }

    public function resend(array $challenge, string $version): array
    {
        abort_unless(($challenge['version'] ?? null) === $version, 403);
        $record = null;
        if ($challenge['id'] ?? null) {
            $record = MembershipApplication::find($challenge['id']);
            if (! $record || ! $this->matches($record, $challenge)) {
                $record = null;
            }
        }

        return $this->issue($record, $challenge['action']);
    }

    private function issue(?MembershipApplication $record, string $action): array
    {
        $code = (string) random_int(10000000, 99999999);
        $purpose = match ($action) {
            'correct' => 'correct your application',
            'withdraw' => 'withdraw your application',
            'receipt' => 'recover your tracking number',
        };
        if ($record) {
            SendAccountMail::deliver($record->contact_email, 'Manage your AssocMap application',
                "Your verification code is $code. Use it within 10 minutes to $purpose. Do not share it.", sensitive: true);
        }

        return $this->context($record ?? new MembershipApplication) + ['action' => $action, 'hash' => Hash::make($code), 'attempts' => 0];
    }

    public function matches(MembershipApplication $record, array $proof): bool
    {
        return isset($proof['mailbox']) && $record->id === $proof['id'] && $record->association_id === $proof['association']
            && $record->revision === $proof['revision'] && $record->status === $proof['status']
            && $record->tracking_access_hash === $proof['receipt']
            && hash('sha256', (string) $record->contact_email) === $proof['mailbox']
            && (! isset($proof['action']) || $proof['action'] === 'receipt' || in_array($proof['action'], $this->available($record), true));
    }

    public function authorized(array $grant, string $version, bool $lock = false): MembershipApplication
    {
        abort_unless(($grant['expires'] ?? 0) > now()->timestamp && ($grant['version'] ?? null) === $version, 403);
        if ($lock) {
            app(AssociationWorkflowAccess::class)->lockAssociation($grant['association'], true);
        }
        $application = MembershipApplication::query()->where('association_id', $grant['association'])->when($lock, fn ($q) => $q->lockForUpdate())->findOrFail($grant['id']);
        abort_unless($this->matches($application, $grant), 409);

        return $application;
    }

    public function act(array $grant, array $data): ?string
    {
        abort_unless(($grant['action'] ?? null) === $data['action'] && in_array($data['action'], ['receipt', 'withdraw'], true), 403);

        return DB::transaction(function () use ($grant, $data) {
            $app = $this->authorized($grant, $data['version'], true);
            if ($data['action'] === 'receipt') {
                $secret = strtoupper(bin2hex(random_bytes(16)));
                $details = $app->encrypted_details === null ? [] : $this->metadata($app->encrypted_details);
                abort_if($details === null, 409);
                $app->encrypted_details = $this->withReceipt($details, $secret, original: false);
                $app->tracking_access_hash = Hash::make($secret);
                $app->save();
                AccountAudit::lifecycle('receipt_replaced', null, application: $app->id);

                $number = $app->tracking_number.'-'.$secret;
                $this->emailReceipt($app->contact_email, DB::table('associations')->where('id', $app->association_id)->value('name'), $number);

                return $number;
            }
            abort_unless(in_array($app->status, ['submitted', 'verified', 'returned'], true), 409);
            AccountAudit::lifecycle('application_withdrawn', null, application: $app->id, changes: ['from' => $app->status]);
            $app->forceFill(['status' => 'withdrawn', 'decided_at' => AssociationMeetings::databaseInstant(now()), 'correction_reason' => null, 'revision' => $app->revision + 1])->save();

            return null;
        }, 3);
    }

    public function withReceipt(array $details, #[\SensitiveParameter] string $secret, bool $original): string
    {
        // Keep credentials sealed even when ordinary application details are read.
        $history = $original || ! isset($details['receipt_history']) ? [] : $this->metadata($details['receipt_history']);
        abort_if($history === null, 409);
        $history[] = ['secret' => $secret, 'issued_at' => now()->utc()->toIso8601String(), 'original' => $original];
        $details['receipt_history'] = Crypt::encryptString(json_encode($history, JSON_THROW_ON_ERROR));

        return Crypt::encryptString(json_encode($details, JSON_THROW_ON_ERROR));
    }

    public function receiptHistory(MembershipApplication $application): array
    {
        $details = $this->metadata($application->encrypted_details);
        $history = $this->metadata($details['receipt_history'] ?? null);
        if (! $history || ! $application->tracking_access_hash
            || ! Hash::check($history[array_key_last($history)]['secret'], $application->tracking_access_hash)) {
            return [];
        }

        return array_map(fn ($entry) => [
            'number' => $application->tracking_number.'-'.$entry['secret'],
            'issued_at' => $entry['issued_at'], 'original' => $entry['original'],
        ], array_reverse($history));
    }

    public function metadata(?string $encrypted): ?array
    {
        try {
            $data = $encrypted ? json_decode(Crypt::decryptString($encrypted), true, 512, JSON_THROW_ON_ERROR) : null;

            return is_array($data) ? $data : null;
        } catch (DecryptException|\JsonException) {
            return null;
        }
    }

    public function correct(array $grant, array $data, array $files): void
    {
        abort_unless(($grant['action'] ?? null) === 'correct', 403);
        $app = $this->authorized($grant, $data['version']);
        abort_unless($app->status === 'returned', 409);
        $details = $this->metadata($app->encrypted_details);
        $documents = $this->metadata($app->encrypted_documents);
        if (! isset($details['municipality_id'], $details['id_type']) || $documents === null) {
            throw ValidationException::withMessages(['application' => 'Your saved application is unavailable. Contact your Field Officer.']);
        }
        $original = $documents;
        $barangay = DB::table('barangays')->where('municipality_id', $details['municipality_id'])->where('id', $data['barangay_id'])->first();
        if (! $barangay || count(preg_split('/\s+/u', trim($data['reason'] ?? ''), -1, PREG_SPLIT_NO_EMPTY)) > 300) {
            throw ValidationException::withMessages(['application' => 'Check your barangay and limit the reason to 300 words.']);
        }
        $idType = isset($files['id_front']) ? $data['id_type'] : $details['id_type'];
        $types = ['photo' => Requirements::REQUIRED_PHOTO, 'residency' => Requirements::REQUIRED_RESIDENCY, 'certificate' => Requirements::OPTIONAL_DOCUMENTS[0],
            'id_front' => "Valid ID: $idType (front)", 'id_back' => "Valid ID: $idType (back)"];
        unset($data['version'],$data['same_person'],$details['fishing_activity_other']);
        unset($details['pending_identity']);
        if (isset($data['identity'])) {
            $proposed = array_replace($app->only('first_name', 'middle_name', 'last_name', 'suffix', 'birth_date'), $data['identity']);
            if (array_diff_assoc($proposed, $app->getAttributes())) {
                $details['pending_identity'] = $proposed;
            }
            unset($data['identity']);
        }
        $data['id_type'] = $idType;
        $data['barangay'] = $barangay->name;
        $stored = [];
        try {
            foreach ($types as $key => $type) {
                if (! isset($files[$key])) {
                    continue;
                }
                $file = $files[$key];
                $path = 'membership-applications/'.$app->reference.'/'.Str::uuid().'.enc';
                $stored[] = $path;
                if (! Storage::disk(config('filesystems.private_uploads'))->put($path, Crypt::encryptString($file->get()))) {
                    throw ValidationException::withMessages(['documents' => 'Upload failed. Please retry.']);
                }
                $documents = array_filter($documents, fn ($doc) => $doc['type'] !== $types[$key] &&
                    ! ($key === 'id_front' && str_starts_with($doc['type'], 'Valid ID: ')));
                $documents[] = ['path' => $path, 'type' => $types[$key], 'mime' => $file->getMimeType(), 'name' => $key.'.'.$file->extension()];
            }
            $superseded = array_filter($original, fn ($doc) => ! in_array($doc['path'], array_column($documents, 'path'), true));
            if ($superseded) {
                $details['superseded_documents'][$app->revision] = array_values($superseded);
            }
            $details = array_replace($details, array_diff_key($data, $types));
            DB::transaction(function () use ($grant, $app, $data, $details, $documents, $stored, $files) {
                $locked = $this->authorized($grant, $grant['version'], true);
                abort_unless($locked->status === 'returned' && $locked->id === $app->id, 409);
                $locked->forceFill(['status' => 'submitted', 'revision' => $locked->revision + 1, 'correction_reason' => null,
                    'contact_number' => $data['mobile'], 'photo_uploaded_at' => isset($files['photo']) ? now() : $locked->photo_uploaded_at,
                    'encrypted_details' => Crypt::encryptString(json_encode($details, JSON_THROW_ON_ERROR)),
                    'encrypted_documents' => Crypt::encryptString(json_encode(array_values($documents), JSON_THROW_ON_ERROR))])->save();
                AccountAudit::lifecycle('application_resubmitted', null, application: $app->id, changes: ['revision' => $locked->revision, 'replacements' => count($stored)]);
            }, 3);
        } catch (\Throwable $e) {
            if ($stored) {
                $current = $this->metadata(DB::table('membership_applications')->useWritePdo()->where('id', $app->id)->value('encrypted_documents'));
                if ($current !== null && ! array_intersect($stored, array_column($current, 'path'))) {
                    Storage::disk(config('filesystems.private_uploads'))->delete($stored);
                }
            }
            throw $e;
        }
    }
}
