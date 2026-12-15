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
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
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
                'attention' => [],
            ])->header('Cache-Control', 'no-store, private');
        }

        $today = $updatedAt->toDateString();
        $counts = $this->overviewCounts($today);
        $associations = $this->recentAssociations($today);
        $coverage = Municipality::query()->inCebu()->select('id')->withAssociationActivity()
            ->get()->countBy(fn (Municipality $area) => $area->activityStatus());
        $attention = [
            'claims' => DB::table('membership_claims')->join('associations', 'associations.id', '=', 'membership_claims.association_id')
                ->whereNull('completed_at')->whereNull('approved_by')->whereNull('associations.archived_at')->count(),
            'issues' => Project::query()->withOpenIssues()->count(),
            'invitations' => $invitations->pending()->where('expires_at', '<=', $updatedAt)->count(),
        ];

        return response()->view('admin.index', compact('counts', 'associations', 'updatedAt', 'coverage', 'attention'))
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
            ->orderByDesc('id')->paginate(10);
    }
}
