<?php

// Loads the administrator dashboard.

namespace App\Http\Controllers;

use App\Http\Middleware\DevelopmentPreview;
use App\Models\Association;
use App\Models\Membership;
use App\Models\Municipality;
use App\Models\Project;
use App\Models\User;
use App\Services\FieldOfficerInvitations;
use App\Support\ProjectSchema;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class AdminDashboardController extends Controller
{
    public function index(Request $request, FieldOfficerInvitations $invitations): Response
    {
        $updatedAt = now('Asia/Manila');
        if ($request->attributes->has(DevelopmentPreview::class)) {
            return response()->view('admin.index', [
                'updatedAt' => $updatedAt,
                'counts' => [],
                'coverage' => collect(),
                'municipalityCount' => 0,
                'attention' => [],
            ])->header('Cache-Control', 'no-store, private');
        }

        $today = $updatedAt->toDateString();
        $counts = $this->overviewCounts($today);
        $associations = $this->recentAssociations($today);
        $coverage = Municipality::query()->inCebu()->select('id')->withAssociationActivity()
            ->get()->countBy(fn (Municipality $area) => $area->activityStatus());
        $municipalityCount = $coverage->sum();
        $attention = [
            'claims' => DB::table('membership_claims')->join('associations', 'associations.id', '=', 'membership_claims.association_id')
                ->whereNull('completed_at')->whereNull('approved_by')->whereNull('associations.archived_at')->count(),
            // TEMP: remove after the projects migrations are applied
            'issues' => ProjectSchema::available() ? Project::query()->withOpenIssues()->count() : 0,
            'invitations' => $invitations->pending()->where('expires_at', '<=', $updatedAt)->count(),
            'municipalities' => $coverage->get('no-association', 0),
        ];

        return response()->view('admin.index', compact('counts', 'associations', 'updatedAt', 'coverage', 'municipalityCount', 'attention'))
            ->header('Cache-Control', 'no-store, private');
    }

    private function overviewCounts(string $today): array
    {
        return [
            'associations' => Association::query()->whereNull('archived_at')->count(),
            'memberships' => Membership::query()->currentOn($today)
                ->whereHas('association', fn (Builder $query) => $query->whereNull('archived_at'))->count(),
            'field_officers' => User::query()->where('is_active', true)
                ->where('staff_role', 'field_officer')->count(),
        ];
    }

    private function recentAssociations(string $today): LengthAwarePaginator
    {
        return Association::query()->whereNull('archived_at')
            ->withRegisterDetails($today)
            ->with(['barangay.municipality' => fn (BelongsTo $municipality) => $municipality->getQuery()->withAssociationActivity()])
            ->orderByDesc('id')->paginate(10);
    }
}
