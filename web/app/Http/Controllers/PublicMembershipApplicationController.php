<?php

// Accepts application details and protects supporting documents until review.

namespace App\Http\Controllers;

use App\Http\Middleware\DevelopmentPreview;
use App\Services\MembershipApplications;
use App\Support\PublicApplicationRequirements;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class PublicMembershipApplicationController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        // Never allow a direct request to turn a preview into a real submission.
        abort_if(DevelopmentPreview::enabled($request), 403);
        $documentTypes = [PublicApplicationRequirements::REQUIRED_PHOTO, PublicApplicationRequirements::REQUIRED_RESIDENCY, ...PublicApplicationRequirements::OPTIONAL_DOCUMENTS];
        $idType = $request->input('id_type');
        $requiresBack = is_string($idType) && (PublicApplicationRequirements::VALID_IDS[$idType]['requires_back'] ?? false);
        $minimumAge = PublicApplicationRequirements::MINIMUM_AGE;
        $eligibleBirthDate = now('Asia/Manila')->subYearsNoOverflow($minimumAge)->toDateString();
        $data = $request->validate([
            'association_id' => ['required', 'integer', Rule::exists('associations', 'id')->whereNull('archived_at')],
            'id_type' => ['required', Rule::in(array_keys(PublicApplicationRequirements::VALID_IDS))],
            'first_name' => ['required', 'string', 'max:100'],
            'middle_name' => ['nullable', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'suffix' => ['nullable', 'string', 'max:30'],
            'suffix_other' => ['exclude_unless:suffix,other', 'required', 'string', 'max:30'],
            'birth_date' => ['bail', 'required', 'date_format:Y-m-d', 'before_or_equal:'.$eligibleBirthDate],
            'sex' => ['required', 'string', Rule::in(PublicApplicationRequirements::SEX_OPTIONS)],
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
            'id_back' => [Rule::requiredIf($requiresBack), 'nullable', 'file', 'mimes:jpg,jpeg,png', 'max:5120'],
            'documents' => ['required', 'array', 'max:'.count($documentTypes)],
            'documents.*' => ['file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
            'document_types' => ['required', 'array', 'max:'.count($documentTypes)],
            'document_types.*' => ['required', 'string', 'distinct:strict', Rule::in($documentTypes)],
        ], [
            'birth_date.before_or_equal' => "Use your correct birth date. You must be at least {$minimumAge} to apply.",
            'id_back.required' => 'Add a photo of the back of your ID.',
            'suffix_other.required' => 'Enter your suffix.',
        ]);

        $selection = $request->session()->get(AssociationDiscoveryController::SELECTION, []);
        $requestedAssociation = $request->route('association') ?? $data['association_id'];
        if ((int) $requestedAssociation !== (int) $data['association_id']
            || (int) ($selection['association_id'] ?? 0) !== (int) $data['association_id']) {
            throw ValidationException::withMessages(['association_id' => 'Review and select your association again before applying.']);
        }
        if ((int) ($selection['municipality_id'] ?? 0) !== (int) $data['municipality_id']) {
            throw ValidationException::withMessages(['municipality_id' => 'Your municipality of residence must match the selected association.']);
        }

        $suffixId = null;
        $suffix = $data['suffix'] ?? null;
        if ($suffix === 'other') {
            $data['suffix'] = $data['suffix_other'];
        } elseif ($suffix !== null) {
            $suffixId = DB::table('name_suffixes')->where('label', $suffix)->value('id');
            if ($suffixId === null) {
                throw ValidationException::withMessages(['suffix' => 'Choose a suffix from the list or select Other.']);
            }
        }
        unset($data['suffix_other']);

        $files = $request->file('documents', []);
        $types = $data['document_types'] ?? [];
        if (count($files) !== count($types) || array_keys($files) !== array_keys($types)) {
            return response()->json(['message' => 'Please reselect the supporting documents and try again.'], 422);
        }
        $photoIndexes = array_keys($types, PublicApplicationRequirements::REQUIRED_PHOTO, true);
        if (count($photoIndexes) !== 1 || ! in_array($files[$photoIndexes[0]]->getMimeType(), ['image/jpeg', 'image/png'], true)) {
            throw ValidationException::withMessages(['documents' => 'Upload one 2×2 ID photo as a JPG or PNG.']);
        }
        if (! in_array(PublicApplicationRequirements::REQUIRED_RESIDENCY, $types, true)) {
            throw ValidationException::withMessages(['documents' => 'Upload a residency certificate or barangay clearance.']);
        }
        if (count(preg_split('/\s+/u', trim($data['reason'] ?? ''), -1, PREG_SPLIT_NO_EMPTY) ?: []) > 300) {
            return response()->json(['message' => 'Your reason must be 300 words or fewer.'], 422);
        }
        $reference = (string) Str::uuid();
        $trackingSecret = strtoupper(bin2hex(random_bytes(16)));
        $accessHash = Hash::make($trackingSecret);
        $stored = [];
        try {
            // Encrypt files before writing them to private storage.
            foreach ($files as $index => $file) {
                $path = 'membership-applications/'.$reference.'/'.Str::uuid().'.enc';
                if (! Storage::disk('local')->put($path, Crypt::encryptString($file->get()))) {
                    throw new \RuntimeException('Unable to save supporting document.');
                }
                $stored[] = ['path' => $path, 'type' => $types[$index], 'name' => $file->getClientOriginalName(), 'mime' => $file->getMimeType()];
            }
            foreach (['front', 'back'] as $side) {
                $file = $request->file('id_'.$side);
                if (! $file) {
                    continue;
                }
                $path = 'membership-applications/'.$reference.'/'.Str::uuid().'.enc';
                if (! Storage::disk('local')->put($path, Crypt::encryptString($file->get()))) {
                    throw new \RuntimeException('Unable to save the ID image.');
                }
                $extension = $file->getMimeType() === 'image/png' ? 'png' : 'jpg';
                $stored[] = ['path' => $path, 'type' => 'Valid ID: '.$data['id_type'].' ('.$side.')',
                    'name' => 'valid-id-'.$side.'.'.$extension, 'mime' => $file->getMimeType()];
            }
            unset($data['documents'], $data['document_types'], $data['privacy_accepted'], $data['id_front'], $data['id_back']);
            $data['privacy_accepted_at'] = now()->toIso8601String();
            $receipt = DB::transaction(function () use ($data, $reference, $stored, $accessHash, $trackingSecret, $suffixId): array {
                // The shared workflow uses the same association lock for opening and submission.
                $association = DB::table('associations')->where('id', $data['association_id'])->lockForUpdate()->first();
                if (! $association || $association->archived_at !== null || ! $association->membership_applications_open) {
                    throw ValidationException::withMessages(['association_id' => 'This association is not accepting applications.']);
                }
                $data = $this->confirmResidence($data, $association->barangay_id);
                $email = Str::lower($data['email']);
                if (DB::table('membership_applications')->where('association_id', $association->id)->where('contact_email', $email)->exists()) {
                    throw ValidationException::withMessages(['email' => 'Contact the association about an existing application.']);
                }
                // Serialize allocations across associations for one Philippine calendar day.
                $submittedAt = now();
                $date = $submittedAt->copy()->setTimezone('Asia/Manila')->toDateString();
                DB::table('membership_application_daily_sequences')->insertOrIgnore(['application_date' => $date, 'last_number' => 0]);
                $sequence = DB::table('membership_application_daily_sequences')->where('application_date', $date)->lockForUpdate()->first();
                $number = $sequence->last_number + 1;
                DB::table('membership_application_daily_sequences')->where('application_date', $date)->update(['last_number' => $number]);
                $first = strtoupper(substr(preg_replace('/[^A-Za-z]/', '', Str::ascii($data['first_name'])), 0, 1)) ?: 'X';
                $last = strtoupper(substr(preg_replace('/[^A-Za-z]/', '', Str::ascii($data['last_name'])), 0, 1)) ?: 'X';
                $tracking = 'AM-'.$first.$last.'-'.str_replace('-', '', $date).'-'.str_pad((string) $number, 6, '0', STR_PAD_LEFT);
                // Reuse the existing workflow's duplicate checks and association lock.
                $application = app(MembershipApplications::class)->submit((string) $association->id, [
                    'first_name' => $data['first_name'], 'middle_name' => $data['middle_name'] ?? null,
                    'last_name' => $data['last_name'], 'birth_date' => $data['birth_date'],
                    'contact_email' => $email, 'contact_number' => $data['mobile'],
                    'consent' => true,
                ]);
                DB::table('membership_applications')->where('id', $application['id'])->update([
                    'submitted_at' => $submittedAt, 'reference' => $reference,
                    'tracking_number' => $tracking, 'tracking_access_hash' => $accessHash,
                    'photo_uploaded_at' => $submittedAt,
                    'name_suffix_id' => $suffixId,
                    'encrypted_details' => Crypt::encryptString(json_encode($data, JSON_THROW_ON_ERROR)),
                    'encrypted_documents' => Crypt::encryptString(json_encode($stored, JSON_THROW_ON_ERROR)),
                ]);

                return ['tracking_number' => $tracking.'-'.$trackingSecret, 'association' => $association->name, 'status' => 'submitted', 'submitted_at' => $submittedAt->toIso8601String()];
            });
        } catch (Throwable $exception) {
            // Avoid leaving files behind when storage or database persistence fails.
            Storage::disk('local')->deleteDirectory('membership-applications/'.$reference);
            throw $exception;
        }

        return response()->json(['reference' => $reference] + $receipt, 201)->header('Cache-Control', 'no-store, private');
    }

    private function confirmResidence(array $application, int $associationBarangay): array
    {
        // Check database geography under lock and keep the readable names used by receipts.
        $associationArea = DB::table('barangays')->where('id', $associationBarangay)->sharedLock()->first();
        $municipality = DB::table('municipalities')->where('id', $application['municipality_id'])
            ->where('is_active', true)->sharedLock()->first();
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
