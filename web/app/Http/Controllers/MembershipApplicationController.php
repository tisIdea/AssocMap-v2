<?php

namespace App\Http\Controllers;

use App\Http\Requests\MembershipApplicationRequest;
use App\Services\MembershipApplications;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class MembershipApplicationController extends Controller
{
    public function index(Request $request, string $association, MembershipApplications $applications): JsonResponse
    {
        return response()->json($applications->reviewQueue($request->user('web'), $association));
    }

    public function setOpen(MembershipApplicationRequest $request, string $association, MembershipApplications $applications): Response
    {
        $applications->setOpen($request->user('web'), $association, $request->boolean('open'));

        return response()->noContent();
    }

    public function store(MembershipApplicationRequest $request, string $association, MembershipApplications $applications): JsonResponse
    {
        return response()->json($applications->submit($association, $request->validated()), 201);
    }

    public function verify(MembershipApplicationRequest $request, string $application, MembershipApplications $applications): JsonResponse
    {
        return response()->json($applications->verify($request->user('web'), $application, $request->validated()));
    }

    public function decide(MembershipApplicationRequest $request, string $application, MembershipApplications $applications): JsonResponse
    {
        return response()->json($applications->decide($request->user('web'), $application, $request->validated()));
    }
}
