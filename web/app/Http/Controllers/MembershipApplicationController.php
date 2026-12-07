<?php

// Accepts application details and protects supporting documents until review.

namespace App\Http\Controllers;

use App\Models\Association;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Throwable;

class MembershipApplicationController extends Controller
{
    public function associations(): JsonResponse
    {
        $associations = Association::query()->whereNull('archived_at')
            ->orderBy('name')->orderBy('id')->get(['id', 'name']);

        return response()->json($associations)->header('Cache-Control', 'no-store');
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'association_id' => ['required', 'integer', Rule::exists('associations', 'id')->whereNull('archived_at')],
            'id_type' => ['required', Rule::in(['PhilSys ID', 'ePhilID', "Driver's license", "Voter's ID"])],
            'first_name' => ['required', 'string', 'max:100'],
            'middle_name' => ['nullable', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'suffix' => ['nullable', 'string', 'max:30'],
            'birth_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'sex' => ['required', 'string', 'max:30'],
            'mobile' => ['required', 'regex:/^09[0-9]{9}$/'],
            'email' => ['nullable', 'email', 'max:254'],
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
            'documents' => ['nullable', 'array', 'max:5'],
            'documents.*' => ['file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
            'document_types' => ['nullable', 'array', 'max:5'],
            'document_types.*' => ['string', Rule::in(['FishR registration proof', 'RSBSA registration proof', 'Barangay Certificate of Residency', 'Barangay Certificate of Fishing or Livelihood', 'Other association-specific document'])],
        ]);

        $files = $request->file('documents', []);
        $types = $data['document_types'] ?? [];
        if (count($files) !== count($types) || array_keys($files) !== array_keys($types)) {
            return response()->json(['message' => 'Please reselect the supporting documents and try again.'], 422);
        }
        if (str_word_count($data['reason'] ?? '') > 300) {
            return response()->json(['message' => 'Your reason must be 300 words or fewer.'], 422);
        }
        $reference = (string) Str::uuid();
        $stored = [];
        try {
            // Encrypt files before writing them to private storage.
            foreach ($files as $index => $file) {
                $path = 'membership-applications/'.$reference.'/'.Str::uuid().'.enc';
                if (! Storage::disk('local')->put($path, Crypt::encryptString($file->get()))) {
                    throw new \RuntimeException('Unable to save supporting document.');
                }
                $stored[] = ['path' => $path, 'type' => $types[$index], 'mime' => $file->getMimeType()];
            }
            unset($data['documents'], $data['document_types'], $data['privacy_accepted']);
            $data['privacy_accepted_at'] = now()->toIso8601String();
            DB::table('membership_applications')->insert([
                'reference' => $reference,
                'association_id' => $data['association_id'],
                'encrypted_details' => Crypt::encryptString(json_encode($data, JSON_THROW_ON_ERROR)),
                'encrypted_documents' => Crypt::encryptString(json_encode($stored, JSON_THROW_ON_ERROR)),
                'status' => 'pending_review',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (Throwable $exception) {
            // Avoid leaving files behind when storage or database persistence fails.
            Storage::disk('local')->deleteDirectory('membership-applications/'.$reference);
            throw $exception;
        }

        return response()->json(['reference' => $reference], 201)->header('Cache-Control', 'no-store, private');
    }
}
