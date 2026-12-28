<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

// Shows only verified login events belonging to the authenticated account.
class AccountLoginHistoryController extends Controller
{
    public function __invoke(Request $request): View
    {
        $authenticated = $request->user('web');
        abort_unless($authenticated?->exists, 403);
        $user = User::query()->useWritePdo()->find($authenticated->getAuthIdentifier());
        abort_unless($user?->is_active, 403);
        $entries = DB::table('audit_logs')->where('actor_id', (string) $user->getAuthIdentifier())
            ->where('event', 'auth.login')->where('outcome', 'success')
            ->select(['occurred_at', 'outcome'])->orderByDesc('occurred_at')->orderByDesc('id')->simplePaginate(25);

        return view('auth.login-history', compact('user', 'entries'));
    }
}
