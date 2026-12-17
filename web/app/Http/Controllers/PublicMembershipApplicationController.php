<?php

// Accepts application details and protects supporting documents until review.

namespace App\Http\Controllers;

use App\Http\Middleware\DevelopmentPreview;
use App\Models\Association;
use App\Services\MembershipApplications;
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
    public function associations(Request $request): JsonResponse
    {
        if (DevelopmentPreview::enabled($request)) {
            // A fixed sample avoids reading or changing the shared database during a preview.
            return response()->json([['id' => 0, 'name' => 'Example Association']])->header('Cache-Control', 'no-store');
        }
        $associations = Association::query()->whereNull('archived_at')->where('membership_applications_open', true)
            ->orderBy('name')->orderBy('id')->get(['id', 'name']);

        return response()->json($associations)->header('Cache-Control', 'no-store');
    }

    public function store(Request $request): JsonResponse
    {
        // Never allow a direct request to turn a preview into a real submission.
        abort_if(DevelopmentPreview::enabled($request), 403);
        $data = $request->validate($this->applicationRules());

        $files = $request->file('documents', []);
        $types = $data['document_types'] ?? [];
        if (array_keys($files) !== array_keys($types)) {
            return response()->json(['message' => 'Please reselect the supporting documents and try again.'], 422);
        }
        $this->validatePhoto($files, $types);
        if (str_word_count($data['reason'] ?? '') > 300) {
            return response()->json(['message' => 'Your reason must be 300 words or fewer.'], 422);
        }
        $reference = (string) Str::uuid();
        $trackingSecret = strtoupper(bin2hex(random_bytes(16)));
        $accessHash = Hash::make($trackingSecret);
        try {
            $stored = $this->storeDocuments($reference, $files, $types);
            unset($data['documents'], $data['document_types'], $data['privacy_accepted']);
            $data['privacy_accepted_at'] = now()->toIso8601String();
            $receipt = DB::transaction(fn (): array => $this->recordApplication($data, $reference, $stored, $accessHash));
        } catch (Throwable $exception) {
            $this->discardUnreferencedDocuments($reference);
            throw $exception;
        }

        $receipt['tracking_number'] .= '-'.$trackingSecret;

        return response()->json(['reference' => $reference] + $receipt, 201)->header('Cache-Control', 'no-store, private');
    }

    private function applicationRules(): array
    {
        return [
            'association_id' => ['required', 'integer', Rule::exists('associations', 'id')->whereNull('archived_at')],
            'id_type' => ['required', Rule::in(['PhilSys ID', 'ePhilID', "Driver's license", "Voter's ID"])],
            'first_name' => ['required', 'string', 'max:100'],
            'middle_name' => ['nullable', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'suffix' => ['nullable', 'string', 'max:30'],
            'birth_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'sex' => ['required', 'string', 'max:30'],
            'mobile' => ['required', 'regex:/^09[0-9]{9}$/'],
            'email' => ['required', 'email', 'max:254'],
            'municipality' => ['required', 'string', 'max:120'],
            'barangay' => ['required', 'string', 'max:120'],
            'address' => ['required', 'string', 'max:120'],
            'fishr' => ['nullable', 'regex:/^[A-Z]{3}-[0-9]{2}-[A-Z0-9]-[0-9]{4}-[0-9]{6}$/'],
            'rsbsa' => ['nullable', 'regex:/^(?:[0-9]{15}|[0-9]{2}-[0-9]{2}-[0-9]{2}-[0-9]{3}-[0-9]{6})$/'],
            'fishing_activity' => ['nullable', 'string', 'max:120'],
            'fishing_activity_other' => ['nullable', 'string', 'max:120'],
            'livelihood' => ['required', 'string', 'max:2000'],
            'reason' => ['nullable', 'string', 'max:2000'],
            'privacy_accepted' => ['accepted'],
            'documents' => ['required', 'array', 'max:6'],
            'documents.*' => ['file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
            'document_types' => ['required', 'array', 'max:6'],
            'document_types.*' => ['string', Rule::in(['2x2 ID photo', 'FishR registration proof', 'RSBSA registration proof', 'Barangay Certificate of Residency', 'Barangay Certificate of Fishing or Livelihood', 'Other association-specific document'])],
        ];
    }

    private function validatePhoto(array $files, array $types): void
    {
        $photoIndexes = array_keys($types, '2x2 ID photo', true);
        if (count($photoIndexes) !== 1 || ! in_array($files[$photoIndexes[0]]->getMimeType(), ['image/jpeg', 'image/png'], true)) {
            throw ValidationException::withMessages(['documents' => 'Upload one 2×2 ID photo as a JPG or PNG.']);
        }
    }

    private function storeDocuments(string $reference, array $files, array $types): array
    {
        $stored = [];
        // Encrypt files before writing them to private storage.
        foreach ($files as $index => $file) {
            $path = 'membership-applications/'.$reference.'/'.Str::uuid().'.enc';
            if (! Storage::disk(config('filesystems.private_uploads'))->put($path, Crypt::encryptString($file->get()))) {
                throw new \RuntimeException('Unable to save supporting document.');
            }
            $stored[] = ['path' => $path, 'type' => $types[$index], 'name' => $file->getClientOriginalName(), 'mime' => $file->getMimeType()];
        }

        return $stored;
    }

    private function recordApplication(array $data, string $reference, array $stored, string $accessHash): array
    {
        // The shared workflow uses the same association lock for opening and submission.
        $association = DB::table('associations')->where('id', $data['association_id'])->lockForUpdate()->first();
        $active = $association !== null && $association->archived_at === null;
        if (! $active || ! $association->membership_applications_open) {
            throw ValidationException::withMessages(['association_id' => 'This association is not accepting applications.']);
        }
        $email = Str::lower($data['email']);
        if (DB::table('membership_applications')->where('association_id', $association->id)->where('contact_email', $email)->exists()) {
            throw ValidationException::withMessages(['email' => 'Contact the association about an existing application.']);
        }
        $submittedAt = now();
        $tracking = $this->allocateTrackingNumber($data, $submittedAt);
        // Reuse the existing workflow's duplicate checks and association lock.
        $application = app(MembershipApplications::class)->submit((string) $association->id, [
            'first_name' => $data['first_name'], 'middle_name' => $data['middle_name'] ?? null,
            'last_name' => $data['last_name'], 'birth_date' => $data['birth_date'],
            'contact_email' => $email, 'contact_number' => $data['mobile'],
            'fishr_number' => $data['fishr'] ?? null, 'rsbsa_number' => $data['rsbsa'] ?? null,
            'consent' => true,
        ]);
        DB::table('membership_applications')->where('id', $application['id'])->update([
            'submitted_at' => $submittedAt, 'reference' => $reference,
            'tracking_number' => $tracking, 'tracking_access_hash' => $accessHash,
            'photo_uploaded_at' => $submittedAt,
            'encrypted_details' => Crypt::encryptString(json_encode($data, JSON_THROW_ON_ERROR)),
            'encrypted_documents' => Crypt::encryptString(json_encode($stored, JSON_THROW_ON_ERROR)),
        ]);

        return ['tracking_number' => $tracking, 'association' => $association->name, 'status' => 'submitted', 'submitted_at' => $submittedAt->toIso8601String()];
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
}
