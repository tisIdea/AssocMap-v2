<?php

namespace App\Http\Controllers;

use App\Http\Requests\AssociationReferenceRequest;
use App\Http\Requests\StoreAssociationRequest;
use App\Models\Association;
use App\Models\Barangay;
use App\Models\FieldAssignment;
use App\Models\Membership;
use App\Models\Municipality;
use App\Models\User;
use App\Services\AssociationOfficerService;
use App\Services\AssociationRegistrationService;
use App\Services\AssociationRosterService;
use App\Services\MembershipDemographics;
use App\Services\RosterSelection;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\MessageBag;
use Illuminate\Support\Str;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AssociationEstablishmentController extends Controller
{
    public function create(): Response
    {
        $today = now('Asia/Manila')->toDateString();
        $fullOfficers = FieldAssignment::query()->select('field_officer_id')
            ->where(function ($query) use ($today) {
                $query->whereNull('ends_on')->orWhere('ends_on', '>', $today);
            })->groupBy('field_officer_id')->havingRaw('COUNT(DISTINCT capacity_slot) >= ?', [4]);

        $officers = User::query()->select('id', 'first_name', 'last_name')
            ->where('is_active', true)->where('staff_role', 'field_officer')
            ->whereNotIn('id', $fullOfficers)->orderBy('last_name')->orderBy('id')->get();
        $municipalities = Municipality::query()->inCebu()->has('barangays')
            ->with(['barangays' => fn ($barangays) => $barangays->orderBy('name')->orderBy('id')])
            ->orderBy('name')->orderBy('id')->get();

        return response()->view('admin.associations.create', compact('today', 'officers', 'municipalities'))
            ->header('Cache-Control', 'no-store, private');
    }

    public function template(): StreamedResponse
    {
        return response()->streamDownload(function () {
            $stream = fopen('php://output', 'w');
            fputcsv($stream, array_keys(AssociationRosterService::COLUMNS), ',', '"', '');
            fclose($stream);
        }, 'assocmap-members-template.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public function preview(StoreAssociationRequest $request, AssociationRosterService $roster): Response
    {
        $details = $request->safe()->except('members_csv');
        $rows = $roster->parse($request->file('members_csv')->getRealPath());
        $payload = [
            'actor_id' => (string) $request->user('web')->getKey(),
            'expires_at' => now()->addMinutes(30)->getTimestamp(),
            'details' => $details,
            'rows' => $rows,
        ];

        return $this->renderPreview($this->renewDraft($request, $payload));
    }

    public function correctDemographics(Request $request, AssociationRosterService $roster): Response|RedirectResponse
    {
        try {
            $payload = $this->readDraft($request);
        } catch (ValidationException $exception) {
            return redirect()->route('admin.associations.create')->withErrors($exception->errors());
        }

        $selection = [];
        try {
            $selection = RosterSelection::decode($request->input('selection'));
            $correction = $request->validate(
                ['correction_row' => ['required', 'integer', 'between:2,1001']] + MembershipDemographics::profileRules(),
            );
            $payload['rows'] = $roster->correctDemographics($payload['rows'], (int) $correction['correction_row'], $correction);
        } catch (ValidationException $exception) {
            $payload['rows'] = $roster->refreshReview($payload['rows']);

            return $this->renderPreview($payload, $selection, $exception->errors(), 422);
        }

        return $this->renderPreview($this->renewDraft($request, $payload), $selection);
    }

    public function store(Request $request, AssociationRegistrationService $registration, AssociationRosterService $roster): Response|RedirectResponse
    {
        try {
            $payload = $this->readDraft($request);
        } catch (ValidationException $exception) {
            return redirect()->route('admin.associations.create')->withErrors($exception->errors());
        }

        $selection = [];
        try {
            $selection = RosterSelection::decode($request->input('selection'));
            $attachment = $request->validate(AssociationReferenceRequest::attachmentRules());

            $registration->register(
                $request->user('web'),
                $payload['details'] + $attachment,
                $payload['rows'],
                $selection,
            );
        } catch (ValidationException $exception) {
            $payload['rows'] = $roster->refreshReview($payload['rows']);

            return $this->renderPreview($payload, $selection, $exception->errors(), 422);
        }

        $request->session()->forget('association_establishment_draft');

        return redirect()->route('admin')->with('status', 'Association established with its Field Officer and approved roster.');
    }

    public function editPresident(Association $association): Response
    {
        $today = now('Asia/Manila')->toDateString();
        abort_if($association->archived_at !== null, 404);
        $memberships = $association->memberships()->where('joined_on', '<=', $today)
            ->where(function ($query) use ($today) {
                $query->whereNull('ended_on')->orWhere('ended_on', '>', $today);
            })->orderBy('last_name')->orderBy('id')->get();

        return response()->view('admin.associations.president', compact('association', 'memberships'))
            ->header('Cache-Control', 'no-store, private');
    }

    public function updatePresident(Request $request, Association $association, AssociationOfficerService $officers): RedirectResponse
    {
        $data = $request->validate([
            'membership_id' => ['required', 'integer', 'min:1'],
            'position' => ['sometimes', 'required', Rule::in(AssociationOfficerService::POSITIONS)],
        ]);
        $membership = Membership::query()->where('association_id', $association->id)->findOrFail($data['membership_id']);
        $position = $data['position'] ?? 'president';
        $officers->appoint($request->user('web'), $association, $membership, $position);

        $label = str($position)->replace('_', ' ')->title();

        return redirect()->route('admin')->with('status', $label.' appointed. Previous terms remain in the history.');
    }

    private function readDraft(Request $request): array
    {
        $payload = $this->decryptDraft($request->input('draft'));
        if (! $this->hasDraftStructure($payload)) {
            throw ValidationException::withMessages(['draft' => 'The roster preview is invalid. Upload the CSV again.']);
        }

        if (! $this->isCurrentDraft($payload, $request)) {
            throw ValidationException::withMessages(['draft' => 'The roster preview expired or was already used. Upload the CSV again.']);
        }

        return $payload;
    }

    private function renewDraft(Request $request, array $payload): array
    {
        $payload['draft_id'] = (string) Str::uuid();
        $request->session()->put('association_establishment_draft', $payload['draft_id']);

        return $payload;
    }

    private function decryptDraft(mixed $token): mixed
    {
        try {
            if (! is_string($token)) {
                throw new DecryptException;
            }

            return json_decode(Crypt::decryptString($token), true, 512, JSON_THROW_ON_ERROR);
        } catch (DecryptException|\JsonException $exception) {
            throw ValidationException::withMessages(['draft' => 'The roster preview is invalid. Upload the CSV again.']);
        }
    }

    private function hasDraftStructure(mixed $payload): bool
    {
        if (! is_array($payload)) {
            return false;
        }

        if (! isset($payload['actor_id'], $payload['expires_at'], $payload['draft_id'], $payload['details'], $payload['rows'])) {
            return false;
        }

        if (! is_array($payload['details'])) {
            return false;
        }

        return is_array($payload['rows'])
            && isset($payload['details']['municipality_id'], $payload['details']['issuing_agency'], $payload['details']['registration_number']);
    }

    private function isCurrentDraft(array $payload, Request $request): bool
    {
        if ($payload['actor_id'] !== (string) $request->user('web')->getKey()) {
            return false;
        }

        if ($payload['expires_at'] < now()->getTimestamp()) {
            return false;
        }

        return $payload['draft_id'] === $request->session()->get('association_establishment_draft');
    }

    private function renderPreview(array $payload, ?array $selection = null, array $validationErrors = [], int $status = 200): Response
    {
        $data = $this->rosterPreviewData($payload['rows'], $selection);
        $data['draftToken'] = Crypt::encryptString(json_encode($payload, JSON_THROW_ON_ERROR));
        $data += $this->registrationPreviewData($payload['details']);
        $data['errors'] = (new ViewErrorBag)->put('default', new MessageBag($validationErrors));

        return response()->view('admin.associations.preview', $data, $status)
            ->header('Cache-Control', 'no-store, private');
    }

    private function rosterPreviewData(array $rows, ?array $selection): array
    {
        $validRows = array_filter($rows, fn (array $row) => $row['valid']);
        $validCount = count($validRows);
        $reviewCount = count(array_filter($validRows, fn (array $row) => $row['requires_review']));
        $readyCount = $validCount - $reviewCount;
        $approved = $selection === null ? array_column($validRows, 'row') : ($selection['approved_rows'] ?? []);
        $approvedRows = array_map('strval', $approved);
        $reviewedRows = array_map('strval', $selection['reviewed_rows'] ?? []);
        $presidentRow = $selection['president_row'] ?? null;

        return compact('rows', 'validCount', 'readyCount', 'reviewCount', 'approvedRows', 'reviewedRows', 'presidentRow');
    }

    private function registrationPreviewData(array $details): array
    {
        $columns = AssociationRosterService::COLUMNS;
        $sexOptions = MembershipDemographics::SEX_OPTIONS;
        $barangay = Barangay::query()->with('municipality')->find($details['barangay_id']);
        $officer = User::query()->select('id', 'first_name', 'last_name')->find($details['field_officer_id']);

        return compact('columns', 'details', 'barangay', 'officer', 'sexOptions');
    }
}
