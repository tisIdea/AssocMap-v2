<?php

namespace Tests\Feature;

use App\Models\OfficerTerm;
use Illuminate\Support\Facades\Crypt;
use Tests\Support\AssociationEstablishmentTestCase;

class AssociationRosterApprovalTest extends AssociationEstablishmentTestCase
{
    public function test_approval_rechecks_birth_dates_from_an_earlier_draft(): void
    {
        $preview = $this->preview($this->roster());
        $payload = json_decode(Crypt::decryptString($preview['token']), true, 512, JSON_THROW_ON_ERROR);
        unset($payload['rows'][0]['data']['birth_date']);
        $draft = Crypt::encryptString(json_encode($payload, JSON_THROW_ON_ERROR));

        $this->submitRoster($draft, $preview['approved'])
            ->assertUnprocessable()->assertViewHas('errors', fn ($errors) => $errors->has('rows.2'));
        $this->assertNothingEstablished();
    }

    public function test_fewer_than_fifteen_approved_members_saves_nothing(): void
    {
        $preview = $this->preview($this->roster(14));
        $this->submitRoster($preview['token'], $preview['approved'])
            ->assertStatus(422)->assertViewHas('errors', fn ($errors) => $errors->has('approved_rows'));
        $this->assertNothingEstablished();
    }

    public function test_approval_rejects_incomplete_or_malformed_selection_payloads(): void
    {
        $preview = $this->preview($this->roster());
        $approvedRows = $preview['approved'];
        $payloads = [
            [],
            ['selection' => '{'],
            ['selection' => str_repeat('x', 12_001)],
            ['selection' => json_encode(['approved_rows' => $approvedRows, 'reviewed_rows' => []], JSON_THROW_ON_ERROR)],
            ['selection' => json_encode(['approved_rows' => $approvedRows, 'reviewed_rows' => [], 'president_row' => ''], JSON_THROW_ON_ERROR)],
            ['selection' => $this->selectionPayload([...$approvedRows, 2], [], null)],
            ['selection' => $this->selectionPayload($approvedRows, [(object) ['row' => 2]], null)],
            ['selection' => $this->selectionPayload($approvedRows, [], 1002)],
        ];

        foreach ($payloads as $payload) {
            $this->post('/admin/associations', ['draft' => $preview['token']] + $payload)->assertUnprocessable();
        }

        $this->submitRoster($preview['token'], $approvedRows, [2])
            ->assertUnprocessable()->assertSee('Confirm only valid rows flagged for review');
        $this->assertNothingEstablished();
    }

    public function test_one_selection_payload_keeps_all_approvals_reviews_and_the_last_president_choice(): void
    {
        $rows = $this->roster(1000);
        foreach ($rows as $index => &$row) {
            $row['first_name'] = 'Matching';
            $row['last_name'] = 'Name';
            $row['birth_date'] = \Illuminate\Support\Carbon::parse('1990-01-01')->addDays($index)->toDateString();
        }
        unset($row);
        $preview = $this->preview($rows);
        $selected = $preview['approved'];
        $this->assertCount(1000, $selected);

        $this->submitRoster($preview['token'], $selected, $selected, 1001)->assertRedirectContains('/admin/associations/');

        $this->assertDatabaseCount('memberships', 1000);
        $this->assertSame('0000001000', OfficerTerm::query()->sole()->membership->rsbsa_number);
    }

    public function test_tampered_preview_and_president_outside_approved_roster_save_nothing(): void
    {
        $preview = $this->preview($this->roster());
        $this->submitRoster($preview['token'], $preview['approved'], presidentRow: 999)
            ->assertStatus(422)->assertSee('must be in the approved roster');
        $this->assertNothingEstablished();

        $this->submitRoster('invalid-token', $preview['approved'])
            ->assertRedirect('/admin/associations/create')->assertSessionHasErrors('draft');
        $this->assertNothingEstablished();
    }
}
