<?php

namespace App\Http\Controllers;

use App\Http\Middleware\DevelopmentPreview;
use App\Http\Requests\InventoryRevisionRequest;
use App\Http\Requests\SaveInputReceiptRequest;
use App\Models\Project;
use App\Models\ProjectInput;
use App\Models\ProjectInputCategory;
use App\Models\ProjectInputReceipt;
use App\Services\Project\DomainRuleException;
use App\Services\Project\InputReceipts;
use App\Services\Project\ProjectStatusGuard;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ProjectInputInventoryController extends Controller
{
    public function __construct(private InputReceipts $receipts, private ProjectStatusGuard $status) {}

    public function index(Request $request, Project $project): JsonResponse
    {
        $actor = $request->user('web');
        abort_unless($actor->can('viewInputInventory', $project), 403);

        try {
            return response()->json($this->receipts->inventory($actor, $project, $request->boolean('workspace')));
        } catch (DomainRuleException) {
            abort(404);
        }
    }

    public function history(Request $request, Project $project, string $input): JsonResponse
    {
        $actor = $request->user('web');
        abort_unless($actor->can('viewInputInventory', $project), 404);

        try {
            $data = DB::transaction(function () use ($request, $actor, $project, $input): array {
                // The write routes keep their duty-scoped input bindings.
                $input = ProjectInput::query()->where('project_id', $project->id)->findOrFail($input);
                $balance = $this->receipts->balance($actor, $project, $input);
                $workspace = $request->boolean('workspace');
                if ($workspace) {
                    $project->refresh();
                }
                $canCorrect = $workspace && $input->voided_at === null && $this->status->allows($project, 'inventory_change')
                    && ! DevelopmentPreview::enabled($request) && $actor->can('correctEntry', $project);
                $query = ProjectInputReceipt::query()->where('input_id', $input->id)->select([
                    'id', 'quantity', 'excess_quantity', 'excess_status', 'received_on', 'receiver_name', 'recorded_by',
                    'covered_role', 'submitted_at', 'replaces_receipt_id',
                ])->withExists('replacement');
                if ($actor->can('recordInput', $project)) {
                    $query->addSelect('excess_explanation', 'fallback_reason', 'correction_reason');
                }
                if ($workspace) {
                    $query->with(['recordedBy:id,first_name,last_name', 'replacement:id,replaces_receipt_id']);
                }
                if ($canCorrect) {
                    $query->withExists('issues');
                }
                $history = $query->orderByDesc('received_on')->orderByDesc('id')->simplePaginate(25);
                $locks = $canCorrect ? $this->receipts->correctionLocks($input, $history->getCollection()) : collect();
                $deferred = $workspace ? $this->receipts->deferredReviews($project, $history->getCollection()->modelKeys()) : collect();
                $history->through(function (ProjectInputReceipt $receipt) use ($workspace, $locks, $canCorrect, $deferred): array {
                    $row = array_replace($receipt->attributesToArray(), [
                        'received_on' => $receipt->received_on->toDateString(),
                        'reported_quantity' => $receipt->reportedQuantity(),
                    ]);
                    unset($row['issues_exists']);
                    if (! $workspace) {
                        return $row;
                    }

                    $recorder = $receipt->recordedBy;

                    return $row + [
                        'recorder_name' => $recorder ? trim($recorder->first_name.' '.$recorder->last_name) : null,
                        'replacement_id' => $receipt->replacement?->id,
                        'review_deferred' => $deferred->contains($receipt->id),
                        'can_correct' => $canCorrect && $locks[$receipt->id] === null,
                        'correction_lock' => $locks[$receipt->id] ?? null,
                    ];
                });

                return $history->toArray() + ['input_id' => $input->id, 'balance' => $balance];
            });
        } catch (DomainRuleException) {
            abort(404);
        }

        return response()->json($data);
    }

    public function store(SaveInputReceiptRequest $request, Project $project, ProjectInput $input): JsonResponse
    {
        $data = $request->validated();

        return $this->save(fn () => $this->receipts->record(
            $request->user('web'), $project, $input, $data['received_on'], (string) $data['quantity'], $data['unit'],
            $data['receiver_name'], $data['fallback_reason'] ?? null, $data['fo_unavailable_reason'] ?? null, $data['operation_key'],
            $data['excess_explanation'] ?? null,
        ));
    }

    public function additional(SaveInputReceiptRequest $request, Project $project): JsonResponse
    {
        $data = $request->validated();

        return $this->save(fn () => $this->receipts->recordAdditional(
            $request->user('web'), $project, $data['item'], ProjectInputCategory::from($data['category']),
            $data['unit'], $data['received_on'], (string) $data['quantity'], $data['receiver_name'],
            $data['fallback_reason'] ?? null, $data['fo_unavailable_reason'] ?? null, $data['operation_key'],
        ));
    }

    public function correct(SaveInputReceiptRequest $request, Project $project, ProjectInput $input, ProjectInputReceipt $receipt): JsonResponse
    {
        $data = $request->validated();

        return $this->save(fn () => $this->receipts->correct(
            $request->user('web'), $project, $input, $receipt, $data['received_on'], (string) $data['quantity'],
            $data['unit'], $data['receiver_name'], $data['reason'], $data['operation_key'],
        ));
    }

    public function revise(InventoryRevisionRequest $request, Project $project, ProjectInput $input, ProjectInputReceipt $receipt): JsonResponse
    {
        return $this->save(fn () => $this->receipts->revise(
            $request->user('web'), $project, $input, $receipt, $request->action(), $request->validated(),
        ));
    }

    private function save(Closure $write): JsonResponse
    {
        try {
            $receipt = $write();
        } catch (DomainRuleException $exception) {
            throw ValidationException::withMessages([$exception->field ?? 'receipt' => $exception->getMessage()]);
        }

        return response()->json(['id' => $receipt->id, 'input_id' => $receipt->input_id,
            'accepted' => $receipt->quantity, 'excess_status' => $receipt->excess_status, 'excess_quantity' => $receipt->excess_quantity], 201);
    }
}
