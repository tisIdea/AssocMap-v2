<?php

namespace App\Http\Controllers;

use App\Http\Requests\SystemUsersRequest;
use App\Services\SystemUserAccess;
use Illuminate\Http\RedirectResponse;

class SystemUserStatusController extends Controller
{
    public function __invoke(SystemUsersRequest $request, string $account, SystemUserAccess $access): RedirectResponse
    {
        $action = $request->validated('action');
        $access->change($request->user(), $account, $action, $request->validated('reason'));

        return back()->with('status', $action === 'deactivate' ? 'Account deactivated.' : 'Account reactivated.');
    }
}
