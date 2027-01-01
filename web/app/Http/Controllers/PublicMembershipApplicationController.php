<?php

// Accepts application details and protects supporting documents until review.

namespace App\Http\Controllers;

use App\Http\Middleware\DevelopmentPreview;
use App\Models\AccountRole;
use App\Models\Municipality;
use App\Services\ApplicantActions;
use App\Services\ApplicantNotifications;
use App\Services\MembershipApplications;
use App\Services\MembershipDemographics;
use App\Services\MembershipEmailProof;
use App\Support\PublicApplicationRequirements;
use Carbon\CarbonInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class PublicMembershipApplicationController extends Controller
{
    public function __construct(private MembershipEmailProof $emailProof, private ApplicantNotifications $notifications) {}

    public function store(Request $request): JsonResponse
    {
        // Never allow a direct request to turn a preview into a real submission.
        abort_if(DevelopmentPreview::enabled($request), 403);
        $data = $request->validate($this->applicationRules(), [
            'birth_date.before_or_equal' => MembershipDemographics::APPLICATION_AGE_MESSAGE,
        ]);

        $selection = $request->session()->get(AssociationDiscoveryController::SELECTION, []);
        if ((string) ($request->route('association') ?? $data['association_id']) !== $data['association_id']
            || (string) ($selection['association_id'] ?? '') !== $data['association_id']) {
            throw ValidationException::withMessages(['association_id' => 'Review and select your association again before applying.']);
        }
        if ((int) ($selection['municipality_id'] ?? 0) !== (int) $data['municipality_id']) {
            throw ValidationException::withMessages(['municipality_id' => 'Your municipality of residence must match the selected association.']);
        }

        $files = $request->file('documents', []);
        $types = $data['document_types'] ?? [];
        if (array_keys($files) !== array_keys($types)) {
            return response()->json(['message' => 'Please reselect the supporting documents and try again.'], 422);
        }
        $this->validatePhoto($files, $types);
        if (! in_array(PublicApplicationRequirements::REQUIRED_RESIDENCY, $types, true)) {
            throw ValidationException::withMessages(['documents' => 'Upload a residency certificate or barangay clearance.']);
        }
        if (count(preg_split('/\s+/u', trim($data['reason'] ?? ''), -1, PREG_SPLIT_NO_EMPTY) ?: []) > 300) {
            return response()->json(['message' => 'Your reason must be 300 words or fewer.'], 422);
        }
        $this->emailProof->requireVerified(MembershipEmailProof::APPLICATION, $data['association_id'], $data['email']);

        // Reject retries before uploading. MembershipApplications checks again under the association lock.
        if (DB::table('membership_applications')->where('association_id', $data['association_id'])
            ->whereIn('status', ['submitted', 'returned', 'verified'])->where('contact_email', Str::lower($data['email']))->exists()) {
            throw ValidationException::withMessages(['email' => 'Contact the association about an existing application.']);
        }
        $reference = (string) Str::uuid();
        $actor = $request->user('web');
        $userId = $actor?->role === AccountRole::AssociationMember && $actor->is_active && $actor->hasVerifiedAssociationIdentity()
            ? $actor->id : null;
        $trackingSecret = strtoupper(bin2hex(random_bytes(16)));
        $accessHash = Hash::make($trackingSecret);
        try {
            $names = [];
            foreach (['front', 'back'] as $side) {
                if ($file = $request->file('id_'.$side)) {
                    $types[] = 'Valid ID: '.$data['id_type'].' ('.$side.')';
                    $files[] = $file;
                    $extension = $file->getMimeType() === 'image/png' ? 'png' : 'jpg';
                    $names[array_key_last($files)] = 'valid-id-'.$side.'.'.$extension;
                }
            }
            $stored = $this->storeDocuments($reference, $files, $types, $names);
            unset($data['documents'], $data['document_types'], $data['privacy_accepted'], $data['id_front'], $data['id_back']);
            $data['privacy_accepted_at'] = now()->toIso8601String();
            $receipt = DB::transaction(fn (): array => $this->recordApplication($data, $reference, $stored, $accessHash, $userId, $trackingSecret), 3);
        } catch (Throwable $exception) {
            $this->discardUnreferencedDocuments($reference);
            throw $exception;
        }

        $request->session()->forget(MembershipEmailProof::APPLICATION);
        $receipt['tracking_number'] .= '-'.$trackingSecret;

        return response()->json(['reference' => $reference] + $receipt, 201)->header('Cache-Control', 'no-store, private');
    }

    private function applicationRules(): array
    {
        $documentTypes = [
            PublicApplicationRequirements::REQUIRED_PHOTO,
            PublicApplicationRequirements::REQUIRED_RESIDENCY,
            ...PublicApplicationRequirements::OPTIONAL_DOCUMENTS,
        ];

        return [
            'association_id' => ['required', 'uuid', Rule::exists('associations', 'id')->whereNull('archived_at')],
            'id_type' => ['required', Rule::in(array_keys(PublicApplicationRequirements::VALID_IDS))],
            'first_name' => ['required', 'string', 'max:100'],
            'middle_name' => ['nullable', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'suffix' => ['nullable', 'string', 'max:30'],
            'birth_date' => MembershipDemographics::adultBirthDateRules(now('Asia/Manila')->toDateString()),
            'sex' => ['required', 'string', Rule::in(array_values(MembershipDemographics::SEX_OPTIONS))],
            'mobile' => ['required', 'regex:/^09[0-9]{9}$/'],
            'email' => ['required', 'email', 'max:254'],
            'municipality_id' => ['required', 'integer', 'min:1'],
            'barangay_id' => ['required', 'integer', 'min:1'],
            'address' => ['required', 'string', 'max:120'],
            'fishing_activity' => ['nullable', 'string', Rule::in(PublicApplicationRequirements::FISHING_ACTIVITIES)],
            'fishing_activity_other' => ['exclude_unless:fishing_activity,Other', 'required', 'string', 'max:120'],
            'livelihood' => ['required', 'string', 'max:2000'],
            'reason' => ['nullable', 'string', 'max:2000'],
            'privacy_accepted' => ['accepted'],
            'id_front' => ['required', 'file', 'mimes:jpg,jpeg,png', 'max:5120'],
            'id_back' => ['nullable', 'file', 'mimes:jpg,jpeg,png', 'max:5120'],
            'documents' => ['required', 'array', 'max:'.count($documentTypes)],
            'documents.*' => ['file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
            'document_types' => ['required', 'array', 'max:'.count($documentTypes)],
            'document_types.*' => ['required', 'string', 'distinct:strict', Rule::in($documentTypes)],
        ];
    }

    private function validatePhoto(array $files, array $types): void
    {
        $photoIndexes = array_keys($types, PublicApplicationRequirements::REQUIRED_PHOTO, true);
        if (count($photoIndexes) !== 1 || ! in_array($files[$photoIndexes[0]]->getMimeType(), ['image/jpeg', 'image/png'], true)) {
            throw ValidationException::withMessages(['documents' => 'Upload one 2×2 ID photo as a JPG or PNG.']);
        }
    }

    private function storeDocuments(string $reference, array $files, array $types, array $names): array
    {
        $stored = [];
        // Encrypt files before writing them to private storage.
        foreach ($files as $index => $file) {
            $path = 'membership-applications/'.$reference.'/'.Str::uuid().'.enc';
            if (! Storage::disk(config('filesystems.private_uploads'))->put($path, Crypt::encryptString($file->get()))) {
                throw new \RuntimeException('Unable to save supporting document.');
            }
            $stored[] = ['path' => $path, 'type' => $types[$index], 'name' => $names[$index] ?? $file->getClientOriginalName(), 'mime' => $file->getMimeType()];
        }

        return $stored;
    }

    private function recordApplication(array $data, string $reference, array $stored, string $accessHash, ?string $userId, #[\SensitiveParameter] string $trackingSecret): array
    {
        // The shared workflow uses the same association lock for opening and submission.
        $association = DB::table('associations')->where('id', $data['association_id'])->lockForUpdate()->first();
        $active = $association !== null && $association->archived_at === null;
        if (! $active || ! $association->membership_applications_open) {
            throw ValidationException::withMessages(['association_id' => 'This association is not accepting applications.']);
        }
        $data = $this->confirmResidence($data, $association->barangay_id);
        $submittedAt = now()->utc();
        $tracking = $this->allocateTrackingNumber($data, $submittedAt);
        $submittedInstant = $submittedAt->toIso8601String();
        // Reuse the existing workflow's duplicate checks and association lock.
        $application = app(MembershipApplications::class)->submit((string) $association->id, [
            'first_name' => $data['first_name'], 'middle_name' => $data['middle_name'] ?? null,
            'last_name' => $data['last_name'], 'suffix' => $data['suffix'] ?? null, 'birth_date' => $data['birth_date'],
            'contact_email' => Str::lower($data['email']), 'contact_number' => $data['mobile'],
            'consent' => true,
        ], $userId);
        DB::table('membership_applications')->where('id', $application['id'])->update([
            'submitted_at' => $submittedInstant, 'reference' => $reference,
            'tracking_number' => $tracking, 'tracking_access_hash' => $accessHash,
            'photo_uploaded_at' => $submittedInstant,
            'encrypted_details' => app(ApplicantActions::class)->withReceipt($data, $trackingSecret, original: true),
            'encrypted_documents' => Crypt::encryptString(json_encode($stored, JSON_THROW_ON_ERROR)),
        ]);

        app(ApplicantActions::class)->emailReceipt(
            Str::lower($data['email']), $association->name, $tracking.'-'.$trackingSecret,
            $submittedAt->copy()->setTimezone('Asia/Manila')->format('F j, Y, g:i A').' (Philippine time)',
        );

        $this->notifications->upcoming($association->id, $association->name, Str::lower($data['email']), $submittedInstant);

        return ['tracking_number' => $tracking, 'association' => $association->name, 'status' => 'submitted', 'submitted_at' => $submittedInstant];
    }

    private function discardUnreferencedDocuments(string $reference): void
    {
        try {
            if (DB::table('membership_applications')->useWritePdo()->where('reference', $reference)->exists()
                || Storage::disk(config('filesystems.private_uploads'))->deleteDirectory('membership-applications/'.$reference)) {
                return;
            }
        } catch (Throwable) {
            // A commit can succeed even when its response fails.
        }

        Log::error('Membership application document cleanup could not be confirmed.', ['reference' => $reference]);
    }

    private function allocateTrackingNumber(array $data, CarbonInterface $submittedAt): string
    {
        // Serialize allocations across associations for one Philippine calendar day.
        $date = $submittedAt->copy()->setTimezone('Asia/Manila')->toDateString();
        DB::table('membership_application_daily_sequences')->insertOrIgnore(['application_date' => $date, 'last_number' => 0]);
        $sequence = DB::table('membership_application_daily_sequences')->where('application_date', $date)->lockForUpdate()->first();
        $number = $sequence->last_number + 1;
        DB::table('membership_application_daily_sequences')->where('application_date', $date)->update(['last_number' => $number]);
        $first = $this->trackingInitial($data['first_name']);
        $last = $this->trackingInitial($data['last_name']);

        return 'AM-'.$first.$last.'-'.str_replace('-', '', $date).'-'.str_pad((string) $number, 6, '0', STR_PAD_LEFT);
    }

    private function trackingInitial(string $name): string
    {
        return strtoupper(substr(preg_replace('/[^A-Za-z]/', '', Str::ascii($name)), 0, 1)) ?: 'X';
    }

    private function confirmResidence(array $application, int $associationBarangay): array
    {
        // Check database geography under lock and keep the readable names used by receipts.
        $associationArea = DB::table('barangays')->where('id', $associationBarangay)->sharedLock()->first();
        $municipality = Municipality::query()->forMembershipDiscovery()->whereKey($application['municipality_id'])
            ->sharedLock()->first();
        if (! $municipality || (int) $associationArea?->municipality_id !== (int) $municipality->id) {
            throw ValidationException::withMessages(['municipality_id' => 'Your municipality of residence must match the selected association.']);
        }
        $barangay = DB::table('barangays')->where('id', $application['barangay_id'])
            ->where('municipality_id', $municipality->id)->sharedLock()->first();
        if (! $barangay) {
            throw ValidationException::withMessages(['barangay_id' => 'Select a barangay within your municipality of residence.']);
        }
        $application['municipality'] = $municipality->name;
        $application['barangay'] = $barangay->name;

        return $application;
    }
}
