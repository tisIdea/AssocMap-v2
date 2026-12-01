<?php

namespace App\Http\Controllers;

use App\Services\AssociationAccountAccess;
use Illuminate\Http\Request;
use Illuminate\View\View;

class MemberWorkspaceController extends Controller
{
    public function index(Request $request, AssociationAccountAccess $access): View
    {
        $user = $request->user('web');
        abort_unless($user->is_active && $user->email_verified_at, 403);
        $memberships = $access->memberships($user)->with('association')->orderBy('association_id')->get();

        return view('member.index', compact('memberships'));
    }

    public function show(Request $request, string $association, AssociationAccountAccess $access): View
    {
        $user = $request->user('web');
        abort_unless($user->is_active && $user->email_verified_at, 403);
        $membership = $access->memberships($user)->where('association_id', $association)->with('association')->firstOrFail();
        $positions = $access->positions($membership);

        return view('member.association', compact('membership', 'positions'));
    }
}
