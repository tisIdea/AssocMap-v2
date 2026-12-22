<?php

use App\Models\AccountRole;
use App\Models\User;
use App\Services\MembershipApplications;
use App\Support\ProjectSchema;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

function verifyReducedSchemaRuntime($app): void
{
    $db = $app['db']->connection('pgsql');
    $db->beginTransaction();
    try {
        $id = static fn () => (string) Str::uuid7();
        $createUser = static function (AccountRole $role) use ($db, $id): User {
            $user = $id();
            $db->table('users')->insert([
                'id' => $user, 'first_name' => 'Rehearsal', 'last_name' => 'Synthetic',
                'role' => $role->value, 'staff_role' => $role->legacy(),
                'email' => "$user@example.invalid", 'email_verified_at' => now(), 'password' => 'disabled-test-account',
            ]);

            return User::query()->findOrFail($user);
        };

        $officer = $createUser(AccountRole::FieldOfficer);
        $unassigned = $createUser(AccountRole::FieldOfficer);
        $president = $createUser(AccountRole::AssociationMember);
        $secretary = $createUser(AccountRole::AssociationMember);
        $association = $id();
        $today = now('Asia/Manila')->toDateString();
        $db->table('associations')->insert([
            'id' => $association, 'name' => 'Synthetic rehearsal association',
            'barangay_id' => $db->table('barangays')->min('id'),
            'created_by' => $officer->id, 'coverage_from' => $today, 'membership_applications_open' => true,
        ]);
        $db->table('field_assignments')->insert([
            'id' => $id(), 'association_id' => $association, 'field_officer_id' => $officer->id,
            'starts_on' => $today, 'capacity_slot' => 1,
        ]);
        foreach ([$president->id => 1, $secretary->id => 3] as $user => $position) {
            $db->table('memberships')->insert([
                'id' => $id(), 'user_id' => $user, 'association_id' => $association,
                'first_name' => 'Rehearsal', 'last_name' => 'Synthetic', 'joined_on' => $today,
                'association_role_id' => $position, 'association_role_set' => true,
            ]);
        }
        $project = $id();
        $commodity = -1;
        $db->table('commodities')->insert(['id' => $commodity, 'name' => "Synthetic commodity $project"]);
        $db->table('projects')->insert([
            'id' => $project, 'project_code' => $project, 'project_name' => 'Synthetic project',
            'association_id' => $association, 'commodity_id' => $commodity,
            'production_system' => 'Fishpond', 'created_by' => $officer->id,
        ]);
        $title = 'Synthetic project training';
        $db->table('project_trainings')->insert([
            'id' => $id(), 'project_id' => $project, 'association_id' => $association,
            'held_on' => $today, 'title' => $title, 'recorded_by' => $officer->id,
        ]);

        $app->instance('request', Request::create('/'));
        requireThat(ProjectSchema::available() && ! ProjectSchema::meetingsAvailable()
            && ! ProjectSchema::membershipAttendanceAvailable(), 'Unexpected reduced-schema capabilities');

        $get = static function (User $actor, string $path) use ($app) {
            $app['auth']->guard('web')->setUser($actor);

            return $app->make(Kernel::class)->handle(Request::create($path, 'GET', [], [], [], ['HTTP_ACCEPT' => 'application/json']));
        };
        foreach ([
            'association feed' => "/member/associations/$association/activities?tab=completed",
            'member schedule' => '/member/schedules?view=week&date='.$today,
            'member program activities' => '/member/program-activities',
        ] as $scenario => $path) {
            $response = $get($secretary, $path);
            requireThat($response->getStatusCode() === 200 && str_contains($response->getContent(), $title),
                "Project training was missing from $scenario (status ".$response->getStatusCode().')');
        }
        foreach (["/member/associations/$association/meetings", "/member/associations/$association/applicants"] as $path) {
            $response = $get($secretary, $path);
            requireThat($response->getStatusCode() === 503
                && str_contains($response->headers->get('Cache-Control', ''), 'no-store'),
                'Unavailable meeting or attendance route did not return a private 503');
        }
        echo "Passed shared activity feed, schedule, program activities, meeting route and attendance route.\n";

        $applications = $app->make(MembershipApplications::class);
        $application = $applications->submit($association, [
            'first_name' => 'Test', 'last_name' => 'Applicant', 'birth_date' => '1991-01-01',
            'contact_email' => $id().'@example.invalid',
        ])['id'];
        $expectValidation = static function (Closure $operation, string $message): void {
            try {
                $operation();
                throw new LogicException('Unavailable decision unexpectedly succeeded');
            } catch (ValidationException $failure) {
                requireThat(in_array($message, $failure->errors()['application'] ?? [], true), 'Unexpected decision validation');
            }
        };
        $expectValidation(fn () => $applications->decide($president, $application, [
            'decision' => 'declined', 'decline_reason' => 'Synthetic invalid-state check',
        ]), 'Verify this application before declining it.');
        try {
            $applications->verify($unassigned, $application, []);
            throw new LogicException('An unassigned officer could verify the application');
        } catch (HttpExceptionInterface $failure) {
            requireThat($failure->getStatusCode() === 404, 'Unexpected out-of-scope verification response');
        }
        requireThat($applications->fieldOfficerReview($officer, $application)->attendance_streak === 0
            && $applications->reviewQueue($president, $association)->count() === 1, 'Application review unavailable');
        requireThat($applications->verify($officer, $application, [])['status'] === 'verified', 'Verification did not remain pending approval');
        $expectValidation(fn () => $applications->decide($president, $application, ['decision' => 'approved']),
            'Approval is unavailable until qualifying meeting attendance can be checked.');
        requireThat($db->table('membership_applications')->where('id', $application)->where('status', 'verified')->whereNull('membership_id')->exists()
            && $db->table('memberships')->where('association_id', $association)->count() === 2,
            'The unavailable approval changed the application or roster');
        requireThat($applications->decide($president, $application, [
            'decision' => 'declined', 'decline_reason' => 'Synthetic reviewed decision',
        ])['status'] === 'declined', 'Decline after verification did not work');
        echo "Passed submission, review, verification, out-of-scope denial, blocked approval and valid decline.\n";
    } finally {
        $db->rollBack();
    }
}
