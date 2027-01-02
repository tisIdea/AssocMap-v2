<?php

namespace App\Http\Controllers;

use App\Http\Middleware\DevelopmentPreview;
use App\Services\QrAttendance;
use App\Support\MembershipDeclineReason;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class MembershipTrackingController extends Controller
{
    public function lookup(Request $request, QrAttendance $attendance): JsonResponse
    {
        // Preview lookups are handled in the browser and must not query real applications.
        abort_if(DevelopmentPreview::enabled($request), 403);
        $attendance->revoke($request->session()->pull('qr_tracking_grant'), $request->session()->getId());
        $credentials = $request->validate([
            'tracking_number' => ['required', 'string', 'max:100'],
        ]);
        $trackingNumber = strtoupper(trim($credentials['tracking_number']));
        if (! preg_match('/^(AM-[A-Z]{2}-[0-9]{8}-[0-9]{6,})-([A-F0-9]{32})$/D', $trackingNumber, $parts)) {
            return response()->json(['message' => 'The tracking number is incorrect.'], 422)->header('Cache-Control', 'no-store, private');
        }
        $application = DB::table('membership_applications')
            ->join('associations', 'membership_applications.association_id', '=', 'associations.id')
            ->where('membership_applications.tracking_number', $parts[1])
            ->select('membership_applications.*', 'associations.name as association_name')->first();

        if (! $application || ! $application->tracking_access_hash || ! Hash::check($parts[2], $application->tracking_access_hash)) {
            return response()->json(['message' => 'The tracking number is incorrect.'], 422)->header('Cache-Control', 'no-store, private');
        }

        $details = json_decode(Crypt::decryptString($application->encrypted_details), true, 512, JSON_THROW_ON_ERROR);
        $documents = json_decode(Crypt::decryptString($application->encrypted_documents), true, 512, JSON_THROW_ON_ERROR);
        $grant = $attendance->authorizeTracking($application, $request->session()->getId());
        $request->session()->put('qr_tracking_grant', $grant);

        return response()->json([
            'tracking_number' => $trackingNumber,
            'association' => $application->association_name,
            'status' => $application->status,
            'decline_reason' => $application->status === 'declined'
                ? MembershipDeclineReason::tryFrom($application->applicant_decline_reason_code ?? '')?->message()
                : null,
            'submitted_at' => $application->submitted_at ? Carbon::parse($application->submitted_at, config('app.timezone'))->toIso8601String() : null,
            'verified_at' => $application->verified_at,
            'decided_at' => $application->decided_at,
            'account_linked' => $application->membership_id !== null && DB::table('memberships')
                ->where('id', $application->membership_id)->whereNotNull('user_id')->exists(),
            'details' => $details,
            'documents' => array_map(fn (array $document) => [
                'type' => $document['type'], 'name' => $document['name'] ?? null,
            ], $documents),
        ])->header('Cache-Control', 'no-store, private');
    }
}
