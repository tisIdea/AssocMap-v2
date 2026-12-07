<?php

namespace App\Http\Controllers;

use App\Http\Middleware\DevelopmentPreview;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class MembershipTrackingController extends Controller
{
    public function lookup(Request $request): JsonResponse
    {
        // Preview lookups are handled in the browser and must not query real applications.
        abort_if(DevelopmentPreview::enabled($request), 403);
        $credentials = $request->validate([
            'tracking_number' => ['required', 'string', 'max:60'],
            'access_code' => ['required', 'string', 'max:40'],
        ]);
        $application = DB::table('membership_applications')
            ->join('associations', 'membership_applications.association_id', '=', 'associations.id')
            ->where('membership_applications.tracking_number', strtoupper(trim($credentials['tracking_number'])))
            ->select('membership_applications.*', 'associations.name as association_name')->first();

        if (! $application || ! $application->tracking_access_hash || ! Hash::check(strtoupper(trim($credentials['access_code'])), $application->tracking_access_hash)) {
            return response()->json(['message' => 'The tracking number or access code is incorrect.'], 422)->header('Cache-Control', 'no-store, private');
        }

        $details = json_decode(Crypt::decryptString($application->encrypted_details), true, 512, JSON_THROW_ON_ERROR);
        $documents = json_decode(Crypt::decryptString($application->encrypted_documents), true, 512, JSON_THROW_ON_ERROR);
        return response()->json([
            'tracking_number' => $application->tracking_number,
            'association' => $application->association_name,
            'status' => $application->status,
            'submitted_at' => $application->submitted_at ? Carbon::parse($application->submitted_at, config('app.timezone'))->toIso8601String() : null,
            'verified_at' => $application->verified_at,
            'decided_at' => $application->decided_at,
            'details' => $details,
            'documents' => array_map(fn (array $document) => [
                'type' => $document['type'], 'name' => $document['name'] ?? null,
            ], $documents),
        ])->header('Cache-Control', 'no-store, private');
    }
}
