<?php

// Loads the administrator dashboard.

namespace App\Http\Controllers;

use App\Http\Middleware\DevelopmentPreview;
use App\Models\Association;
use App\Models\Municipality;
use App\Models\Project;
use App\Models\User;
use App\Services\AdminNavigationBadges;
use App\Services\FieldOfficerInvitations;
use App\Support\ProjectSchema;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class AdminDashboardController extends Controller
{
    public function index(Request $request, FieldOfficerInvitations $invitations, AdminNavigationBadges $badges): Response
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
        $counts = $this->overviewCounts();
        $associations = $this->recentAssociations($today);
        $coverage = Municipality::query()->inCebu()->select('id')->withAssociationActivity()
            ->get()->countBy(fn (Municipality $area) => $area->activityStatus());
        $attention = [
            ...$badges->counts(),
            // TEMP: remove after the projects migrations are applied
            'issues' => ProjectSchema::available() ? Project::query()->withOpenIssues()->count() : 0,
            'invitations' => $invitations->pending()->where('expires_at', '<=', $updatedAt->toIso8601String())->count(),
            'municipalities' => $coverage->get('no-association', 0),
        ];

        return response()->view('admin.index', compact('counts', 'associations', 'updatedAt', 'coverage', 'attention'))
            ->header('Cache-Control', 'no-store, private');
    }

    public function navigationBadges(AdminNavigationBadges $badges): JsonResponse
    {
        return response()->json($badges->counts());
    }

    private function overviewCounts(): array
    {
        return [
            'associations' => Association::query()->whereNull('archived_at')->count(),
            'users' => User::query()->count(),
            'field_officers' => User::query()->where('is_active', true)
                ->where('staff_role', 'field_officer')->count(),
            'projects' => ProjectSchema::available() ? Project::query()->count() : 0,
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
