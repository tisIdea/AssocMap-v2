<?php

namespace App\Http\Controllers;

use App\Http\Middleware\DevelopmentPreview;
use App\Models\MembershipApplication;
use App\Services\MembershipApplications;
use App\Services\MembershipClaims;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class MembershipTrackingController extends Controller
{
    public function lookup(Request $request, MembershipApplications $applications, MembershipClaims $claims): JsonResponse
    {
        // Preview lookups are handled in the browser and must not query real applications.
        abort_if(DevelopmentPreview::enabled($request), 403);
        $number = $request->post('tracking_number');
        if (! is_string($number) || strlen($number) > 100) {
            return $this->invalidTrackingNumber();
        }
        $trackingNumber = strtoupper(trim($number));
        if (! preg_match('/^(AM-[A-Z]{2}-[0-9]{8}-[0-9]{6,})-([A-F0-9]{32})$/D', $trackingNumber, $parts)) {
            return $this->invalidTrackingNumber();
        }
        $application = MembershipApplication::query()
            ->join('associations', 'membership_applications.association_id', '=', 'associations.id')
            ->where('membership_applications.tracking_number', $parts[1])
            ->first([
                'membership_applications.id', 'association_id', 'membership_id', 'tracking_access_hash',
                'membership_applications.status', 'submitted_at', 'consented_at', 'verified_at', 'decided_at',
                'associations.name as association_name',
            ]);

        $accessHash = $application?->tracking_access_hash;
        if (! $accessHash || ! Hash::check($parts[2], $accessHash)) {
            return $this->invalidTrackingNumber();
        }

        $access = $claims->trackingAccess($application, $request->user('web'));

        return response()->json([
            'association' => $application->association_name,
            'status' => $application->status,
            'submitted_at' => $this->instant($application->submitted_at),
            'verified_at' => $this->instant($application->verified_at),
            'decided_at' => $this->instant($application->decided_at),
            'attendance' => $applications->trackingAttendance($application),
            'account_access' => $access,
            'account_linked' => $access === 'active',
        ])->header('Cache-Control', 'no-store, private');
    }

    private function instant(?string $value): ?string
    {
        return $value ? Carbon::parse($value, config('app.timezone'))->utc()->toIso8601String() : null;
    }

    private function invalidTrackingNumber(): JsonResponse
    {
        return response()->json(['message' => 'The tracking number is incorrect.'], 422)->header('Cache-Control', 'no-store, private');
    }
}
