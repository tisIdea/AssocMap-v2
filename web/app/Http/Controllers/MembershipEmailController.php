<?php

namespace App\Http\Controllers;

use App\Http\Middleware\DevelopmentPreview;
use App\Models\Association;
use App\Services\MembershipEmailProof;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class MembershipEmailController extends Controller
{
    public function send(Request $request, MembershipEmailProof $proof): Response
    {
        [$purpose, $context] = $this->scope($request);
        $data = $request->validate(['email' => 'required|string|email:rfc|max:254']);
        $proof->send($purpose, $context, $data['email']);

        return response()->noContent();
    }

    public function verify(Request $request, MembershipEmailProof $proof): Response
    {
        [$purpose, $context] = $this->scope($request);
        $data = $request->validate(['email' => 'required|string|email:rfc|max:254', 'code' => 'required|string|digits:8']);
        $proof->verify($purpose, $context, $data['email'], $data['code']);

        return response()->noContent();
    }

    private function scope(Request $request): array
    {
        abort_if(DevelopmentPreview::enabled($request), 403);
        if ($request->routeIs('account.replacement.*')) {
            $activation = $request->session()->get('membership_activation');
            abort_unless(($activation['identity_version'] ?? null) === 2 && isset($activation['request_id'])
                && $activation['started_at'] > now()->timestamp - 3600, 403);

            return [MembershipEmailProof::REPLACEMENT, $activation['request_id']];
        }

        $id = $request->session()->get(AssociationDiscoveryController::SELECTION.'.association_id');
        abort_unless($id && Association::query()->whereKey($id)->whereNull('archived_at')
            ->where('membership_applications_open', true)->exists(), 403);

        return [MembershipEmailProof::APPLICATION, $id];
    }
}
