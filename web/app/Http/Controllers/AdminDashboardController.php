<?php

namespace App\Http\Controllers;

use App\Models\Association;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Response;

class AdminDashboardController extends Controller
{
    public function index(): Response
    {
        $updatedAt = now('Asia/Manila');
        $today = $updatedAt->toDateString();
        $counts = $this->overviewCounts($today);
        $associations = $this->recentAssociations($today);

        return response()->view('admin.index', compact('counts', 'associations', 'updatedAt'))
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
