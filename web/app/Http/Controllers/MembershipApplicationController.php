<?php

namespace App\Http\Controllers;

use App\Http\Requests\MembershipApplicationRequest;
use App\Services\MembershipApplications;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

class MembershipApplicationController extends Controller
{
    public function index(Request $request, string $association, MembershipApplications $applications): JsonResponse|View
    {
        $queue = $applications->reviewQueue($request->user('web'), $association);

        return $request->expectsJson() ? response()->json($queue)
            : view('memberships.applications', ['queue' => $queue, 'association' => $association, 'role' => $request->user('web')->staff_role]);
    }

    public function setOpen(MembershipApplicationRequest $request, string $association, MembershipApplications $applications): Response|RedirectResponse
    {
        $applications->setOpen($request->user('web'), $association, $request->boolean('open'));

        return $request->expectsJson() ? response()->noContent() : back(303)->with('status', 'Applications setting saved.');
    }

    public function store(MembershipApplicationRequest $request, string $association, MembershipApplications $applications): JsonResponse
    {
        return response()->json($applications->submit($association, $request->validated()), 201);
    }

    public function verify(MembershipApplicationRequest $request, string $application, MembershipApplications $applications): JsonResponse|RedirectResponse
    {
        $result = $applications->verify($request->user('web'), $application, $request->validated());

        return $request->expectsJson() ? response()->json($result) : back(303)->with('status', 'Application updated.');
    }

    public function decide(MembershipApplicationRequest $request, string $application, MembershipApplications $applications): JsonResponse|RedirectResponse
    {
        $result = $applications->decide($request->user('web'), $application, $request->validated());

        return $request->expectsJson() ? response()->json($result) : back(303)->with('status', 'Application updated.');
    }
}
