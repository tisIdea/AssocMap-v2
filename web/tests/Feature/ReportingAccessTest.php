<?php

namespace Tests\Feature;

use App\Services\Reporting\ReportingAccess;
use App\Models\AccountRole;
use App\Models\AccountStatus;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Tests\TestCase;

final class ReportingAccessTest extends TestCase
{
    public function test_guest_cannot_query_reporting_projects(): void
    {
        $this->expectException(AuthorizationException::class);
        (new ReportingAccess)->projects();
    }

    public function test_guest_cannot_export_reports(): void
    {
        $this->expectException(AuthorizationException::class);
        (new ReportingAccess)->authorizeExport();
    }

    public function test_authenticated_current_branch_user_is_denied_if_phase_seven_roles_are_missing(): void
    {
        if (class_exists(AccountRole::class) && class_exists(AccountStatus::class) && method_exists(User::class, 'recognizedRole')) {
            $this->markTestSkipped('This regression exercises the current branch without the Phase 7 role contract.');
        }

        $user = new User;
        $user->exists = true;
        $this->actingAs($user, 'web');
        $this->expectException(AuthorizationException::class);
        (new ReportingAccess)->projects();
    }

    public function test_authenticated_current_branch_user_cannot_export_without_phase_seven_roles(): void
    {
        if (class_exists(AccountRole::class) && class_exists(AccountStatus::class) && method_exists(User::class, 'recognizedRole')) {
            $this->markTestSkipped('This regression exercises the current branch without the Phase 7 role contract.');
        }

        $user = new User;
        $user->exists = true;
        $this->actingAs($user, 'web');
        $this->expectException(AuthorizationException::class);
        (new ReportingAccess)->authorizeExport();
    }
}
