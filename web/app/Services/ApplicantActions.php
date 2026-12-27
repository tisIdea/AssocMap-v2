<?php

namespace App\Services;

use App\Jobs\SendAccountMail;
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
    public function challenge(array $data): array
    {
        $record = MembershipApplication::query()->where('contact_email', Str::lower($data['email']))
            ->where('birth_date', $data['birth_date'])->whereRaw('lower(last_name)=?', [mb_strtolower($data['last_name'])])
            ->when(filled($data['association'] ?? null), fn ($q) => $q->whereIn('association_id',
                DB::table('associations')->select('id')->whereRaw('lower(name)=?', [mb_strtolower($data['association'])])))
            ->whereNotNull('tracking_number')->orderByDesc('submitted_at')->orderByDesc('id')->first();
        $code = (string) random_int(10000000, 99999999);
        if ($record) {
            SendAccountMail::deliver($record->contact_email, 'Manage your AssocMap application', "Your verification code is $code. Use it within 10 minutes. Do not share it.", sensitive: true);
        }

        return ['id' => $record?->id, 'revision' => $record?->revision, 'receipt' => $record?->tracking_access_hash, 'hash' => Hash::make($code), 'expires' => now()->addMinutes(10)->timestamp, 'attempts' => 0];
    }

    public function authorized(array $grant, string $version, bool $lock = false): MembershipApplication
    {
        abort_unless(($grant['expires'] ?? 0) > now()->timestamp && ($grant['version'] ?? null) === $version, 403);
        if ($lock) {
            app(AssociationWorkflowAccess::class)->lockAssociation($grant['association'], true);
        }
        $application = MembershipApplication::query()->where('association_id', $grant['association'])->when($lock, fn ($q) => $q->lockForUpdate())->findOrFail($grant['id']);
        abort_unless($grant['revision'] === $application->revision && $grant['status'] === $application->status
            && $grant['receipt'] === $application->tracking_access_hash, 409);

        return $application;
    }

    public function act(array $grant, array $data): ?string
    {
        return DB::transaction(function () use ($grant, $data) {
            $app = $this->authorized($grant, $data['version'], true);
            if ($data['action'] === 'receipt') {
                $secret = strtoupper(bin2hex(random_bytes(16)));
                $app->tracking_access_hash = Hash::make($secret);
                $app->save();
                AccountAudit::lifecycle('receipt_replaced', null, application: $app->id);

                return $app->tracking_number.'-'.$secret;
            }
            abort_unless(in_array($app->status, ['submitted', 'verified', 'returned'], true), 409);
            AccountAudit::lifecycle('application_withdrawn', null, application: $app->id, changes: ['from' => $app->status]);
            $app->forceFill(['status' => 'withdrawn', 'decided_at' => AssociationMeetings::databaseInstant(now()), 'correction_reason' => null, 'revision' => $app->revision + 1])->save();

            return null;
        }, 3);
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
