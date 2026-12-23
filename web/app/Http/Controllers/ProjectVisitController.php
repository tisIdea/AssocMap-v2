<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreProjectVisitRequest;
use App\Services\Project\DomainRuleException;
use App\Services\ProjectRecordService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;

class ProjectVisitController extends Controller
{
    public function __construct(private ProjectRecordService $records) {}

    public function storeVisit(StoreProjectVisitRequest $request, string $project): JsonResponse|RedirectResponse
    {
        try {
            $visit = $this->records->recordVisit($request->user('web'), $project, $request->validated());
        } catch (DomainRuleException $exception) {
            throw ValidationException::withMessages(['project' => $exception->getMessage()]);
        }

        return $request->expectsJson() ? response()->json($visit, 201)
            : redirect()->route('field-officer.projects.show', ['project' => $project, 'tab' => 'visits'])->with('status', 'Visit recorded.');
    }
}
