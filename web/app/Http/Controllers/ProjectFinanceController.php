<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProjectFinanceRequest;
use App\Models\FinanceEntryType;
use App\Models\HarvestUsePurpose;
use App\Models\Project;
use App\Models\ProjectExpense;
use App\Models\ProjectHarvest;
use App\Models\ProjectHarvestSale;
use App\Models\ProjectHarvestUse;
use App\Models\ProjectInput;
use App\Models\ProjectProductionCycle;
use App\Services\Project\DomainRuleException;
use App\Services\Project\Finances;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use League\Flysystem\FilesystemException;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class ProjectFinanceController extends Controller
{
    public function __construct(private Finances $finances) {}

    public function sale(ProjectFinanceRequest $request, Project $project, ProjectProductionCycle $cycle, ProjectHarvest $harvest): JsonResponse
    {
        $data = $request->validated();
        $sale = $this->run(fn () => $this->finances->sale(
            $request->user('web'), $project, $harvest, $data['sale_date'], (string) $data['quantity_sold'], (string) $data['unit_price'],
            $data['buyer'] ?? null, $data['fallback_reason'] ?? null, $data['fo_unavailable_reason'] ?? null, $request->file('evidence'), $request->operation(),
        ));

        return response()->json(['id' => $sale->id], 201);
    }

    public function useHarvest(ProjectFinanceRequest $request, Project $project, ProjectProductionCycle $cycle, ProjectHarvest $harvest): JsonResponse
    {
        $data = $request->validated();
        $use = $this->run(fn () => $this->finances->useHarvest(
            $request->user('web'), $project, $harvest, $data['used_on'], (string) $data['quantity_used'], HarvestUsePurpose::from($data['purpose']),
            $data['fallback_reason'] ?? null, $data['fo_unavailable_reason'] ?? null, $request->operation(),
        ));

        return response()->json(['id' => $use->id], 201);
    }

    public function expense(ProjectFinanceRequest $request, Project $project): JsonResponse
    {
        $data = $request->validated();
        $input = isset($data['input_id']) ? ProjectInput::query()->where('project_id', $project->id)->findOrFail($data['input_id']) : null;
        $cycle = isset($data['cycle_id']) ? $project->cycles()->findOrFail($data['cycle_id']) : null;
        $expense = $this->run(fn () => $this->finances->expense(
            $request->user('web'), $project, $data['incurred_on'], $data['category'], (string) $data['amount'],
            $input, $cycle, $data['fallback_reason'] ?? null, $data['fo_unavailable_reason'] ?? null, $request->operation(),
        ));

        return response()->json(['id' => $expense->id], 201);
    }

    public function invest(ProjectFinanceRequest $request, Project $project): JsonResponse
    {
        $data = $request->validated();
        $expense = isset($data['expense_id']) ? $project->expenses()->findOrFail($data['expense_id']) : null;
        $plan = $this->run(fn () => $this->finances->invest(
            $request->user('web'), $project, $data['planned_on'], $data['source'] ?? null, isset($data['amount']) ? (string) $data['amount'] : null,
            $expense, $data['fallback_reason'] ?? null, $data['fo_unavailable_reason'] ?? null, $request->operation(),
        ));

        return response()->json(['id' => $plan->id], 201);
    }

    public function index(Request $request, Project $project, FinanceEntryType $type): JsonResponse
    {
        $this->authorizeRead($project);

        return response()->json($this->run(fn () => $this->finances->history($request->user('web'), $project, $type)));
    }

    public function show(Request $request, Project $project, FinanceEntryType $type, string $entry): JsonResponse
    {
        $this->authorizeRead($project);

        return response()->json($this->run(fn () => $this->finances->history($request->user('web'), $project, $type, $entry)));
    }

    public function pending(Request $request, Project $project, FinanceEntryType $type): JsonResponse
    {
        $this->authorizeRead($project, 'reviewFinance');

        return response()->json($this->run(fn () => $this->finances->history($request->user('web'), $project, $type, pending: true)));
    }

    public function review(ProjectFinanceRequest $request, Project $project, FinanceEntryType $type, string $entry): Response
    {
        $record = $this->entry($project, $type, $entry);
        $this->run(fn () => $this->finances->review(
            $request->user('web'), $project, $record, $request->validated('decision') === 'verify', $request->validated('reason'), $request->operation(),
            $request->validated('entry_version'),
        ));

        return response()->noContent();
    }

    public function resubmit(ProjectFinanceRequest $request, Project $project, FinanceEntryType $type, string $entry): Response
    {
        $record = $this->entry($project, $type, $entry);
        $this->run(fn () => $this->finances->resubmit(
            $request->user('web'), $project, $record, $this->changes($request), reason: $request->validated('fallback_reason'),
            foUnavailableReason: $request->validated('fo_unavailable_reason'), operation: $request->operation(),
            revisionReason: $request->validated('reason'), version: $request->validated('entry_version'), evidence: $request->file('evidence'),
        ));

        return response()->noContent();
    }

    public function correct(ProjectFinanceRequest $request, Project $project, FinanceEntryType $type, string $entry): Response
    {
        $record = $this->entry($project, $type, $entry);
        $this->run(fn () => $this->finances->correct($request->user('web'), $project, $record, $this->changes($request),
            $request->validated('reason'), $request->operation(), $request->validated('entry_version'), $request->file('evidence')));

        return response()->noContent();
    }

    public function withdraw(ProjectFinanceRequest $request, Project $project, FinanceEntryType $type, string $entry): Response
    {
        $record = $this->entry($project, $type, $entry);
        $this->run(fn () => $this->finances->withdraw($request->user('web'), $project, $record,
            $request->validated('reason'), $request->validated('fallback_reason'), $request->operation(), $request->validated('entry_version')));

        return response()->noContent();
    }

    public function propose(ProjectFinanceRequest $request, Project $project, FinanceEntryType $type, string $entry): Response
    {
        $record = $this->entry($project, $type, $entry);
        $this->run(fn () => $this->finances->propose($request->user('web'), $project, $record, $request->validated('kind'),
            $this->changes($request), $request->validated('reason'), $request->validated('fallback_reason'),
            $request->operation(), $request->validated('entry_version'), $request->file('evidence')));

        return response()->noContent();
    }

    public function decideChange(ProjectFinanceRequest $request, Project $project, FinanceEntryType $type, string $entry, string $change): Response
    {
        $record = $this->entry($project, $type, $entry);
        $this->run(fn () => $this->finances->decideChange($request->user('web'), $project, $record, $change,
            $request->validated('decision') === 'approve', $request->validated('reason'), $request->operation()));

        return response()->noContent();
    }

    private function changes(ProjectFinanceRequest $request): array
    {
        $changes = $request->safe()->only(['amount', 'category', 'incurred_on', 'quantity_sold', 'unit_price', 'sale_date', 'buyer',
            'quantity_used', 'purpose', 'used_on']);
        $changes = array_map(fn ($value) => $value === null ? null : (string) $value, $changes);
        if (isset($changes['purpose'])) {
            $changes['purpose'] = HarvestUsePurpose::from($changes['purpose']);
        }

        return $changes;
    }

    public function summary(Request $request, Project $project, ProjectProductionCycle $cycle): JsonResponse
    {
        $this->authorizeRead($project);

        return response()->json($this->run(fn () => $this->finances->summary($request->user('web'), $project, $cycle)));
    }

    public function evidence(Request $request, Project $project, string $entry, ?string $change = null): StreamedResponse
    {
        $this->authorizeRead($project, 'recordFinance');
        $key = $this->run(fn () => $this->finances->evidence($request->user('web'), $project, $entry, $change));
        abort_unless(is_string($key) && preg_match('/\Aproject-sales\/[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}\.(jpg|png|webp|pdf)\z/', $key, $matches), 404);
        $mime = match ($matches[1]) {
            'jpg' => 'image/jpeg',
            'png' => 'image/png',
            'webp' => 'image/webp',
            'pdf' => 'application/pdf',
        };

        try {
            $stream = Storage::disk(config('filesystems.private_uploads'))->readStream($key);
        } catch (FilesystemException) {
            abort(503, 'The evidence is temporarily unavailable.');
        }
        abort_unless(is_resource($stream), 404);

        return response()->streamDownload(function () use ($stream): void {
            try {
                fpassthru($stream);
            } finally {
                fclose($stream);
            }
        }, 'sale-evidence.'.$matches[1], [
            'Content-Type' => $mime, 'Cache-Control' => 'no-store, private', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function entry(Project $project, FinanceEntryType $type, string $id): ProjectExpense|ProjectHarvestSale|ProjectHarvestUse
    {
        return $type->records($project)->findOrFail($id);
    }

    private function authorizeRead(Project $project, ?string $ability = null): void
    {
        abort_if($project->archived_at !== null || Gate::denies('view', $project), 404);
        if ($ability !== null) {
            Gate::authorize($ability, $project);
        }
    }

    private function run(Closure $action): mixed
    {
        try {
            return $action();
        } catch (DomainRuleException $exception) {
            throw ValidationException::withMessages(['finance' => $exception->getMessage()]);
        }
    }
}
