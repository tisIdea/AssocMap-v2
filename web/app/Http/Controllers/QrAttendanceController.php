<?php

namespace App\Http\Controllers;

use App\Http\Middleware\DevelopmentPreview;
use App\Services\QrAttendance;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class QrAttendanceController extends Controller
{
    public function __construct(private QrAttendance $attendance) {}

    public function tracking(Request $request): JsonResponse
    {
        return $this->response($this->attendance->meetings($this->grant($request), $request->session()->getId()));
    }

    public function issue(Request $request): JsonResponse
    {
        $meeting = $request->validate(['meeting' => ['required', 'string', 'max:36']])['meeting'];

        return $this->response($this->attendance->issue($this->grant($request), $request->session()->getId(), $meeting));
    }

    public function reset(Request $request): JsonResponse
    {
        $this->attendance->revoke($request->session()->pull('qr_tracking_grant'), $request->session()->getId());

        return $this->response([]);
    }

    public function open(Request $request, string $association, string $meeting): JsonResponse
    {
        $this->attendance->open($request->user('web'), $association, $meeting);

        return $this->response(['open' => true]);
    }

    public function scan(Request $request, string $association, string $meeting): JsonResponse
    {
        $token = $request->validate(['token' => ['required', 'regex:/\A[a-f0-9]{64}\z/']])['token'];

        return $this->response($this->attendance->scan($request->user('web'), $request->session()->getId(), $association, $meeting, $token));
    }

    public function confirm(Request $request, string $association, string $meeting): JsonResponse
    {
        $data = $request->validate(['receipt' => ['required', 'regex:/\A[a-f0-9]{64}\z/'], 'cancel' => ['sometimes', 'boolean']]);

        return $this->response($this->attendance->confirm($request->user('web'), $request->session()->getId(), $association, $meeting, $data['receipt'], $data['cancel'] ?? false));
    }

    public function summary(Request $request, string $association, string $meeting): JsonResponse
    {
        $data = $request->validate(['version' => ['sometimes', 'required', 'regex:/\A[a-f0-9]{64}\z/']]);

        return $this->response($this->attendance->summary($request->user('web'), $association, $meeting, $data['version'] ?? null));
    }

    private function grant(Request $request): string
    {
        abort_if(DevelopmentPreview::enabled($request), 403);
        $grant = $request->session()->get('qr_tracking_grant');
        abort_unless(is_string($grant), 403, 'Enter your private tracking number again.');

        return $grant;
    }

    private function response(array $data): JsonResponse
    {
        return response()->json($data)->header('Cache-Control', 'no-store, private');
    }
}
