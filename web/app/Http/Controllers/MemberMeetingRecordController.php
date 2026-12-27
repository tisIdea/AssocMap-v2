<?php

namespace App\Http\Controllers;

use App\Models\AssociationPosition;
use App\Services\AssociationAccountAccess;
use App\Services\AssociationWorkflowAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class MemberMeetingRecordController extends Controller
{
    public function __construct(
        private AssociationWorkflowAccess $access,
        private AssociationAccountAccess $accounts,
    ) {}

    public function __invoke(Request $request, string $association, string $meeting): View
    {
        $data = DB::transaction(function () use ($request, $association, $meeting): array {
            $actor = $this->access->lockActor($request->user('web'), null);
            $association = $this->access->lockAssociation($association);
            $this->access->requireMember($actor, $association->id);
            $meeting = DB::table('association_meetings')->where('association_id', $association->id)->where('id', $meeting)->firstOrFail();
            $canManageMeeting = $this->accounts->canActAs($actor, $association->id, 'secretary')
                || $this->accounts->coversVacancy($actor, $association->id, AssociationPosition::Secretary);

            return compact('association', 'meeting', 'canManageMeeting');
        }, 3);

        return view('member.activity-record', $data);
    }
}
