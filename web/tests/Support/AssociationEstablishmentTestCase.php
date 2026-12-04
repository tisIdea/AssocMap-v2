<?php

namespace Tests\Support;

use App\Services\AssociationRosterService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

abstract class AssociationEstablishmentTestCase extends AssociationTestCase
{
    protected function preview(array $rows, ?array $header = null, array $details = []): array
    {
        $response = $this->actingAs($this->admin, 'web')->post('/admin/associations/preview', $details + [
            'name' => 'New Association', 'barangay_id' => $this->barangayId, 'field_officer_id' => $this->officer->id,
            'municipality_id' => DB::table('barangays')->where('id', $this->barangayId)->value('municipality_id'),
            'issuing_agency' => 'DOLE', 'registration_number' => '0001/ABC',
            'members_csv' => $this->csv($rows, $header),
        ])->assertOk()->assertViewIs('admin.associations.preview');
        $parsed = $response->viewData('rows');

        return [
            'token' => $response->viewData('draftToken'),
            'rows' => $parsed,
            'approved' => array_column(array_filter($parsed, fn (array $row) => $row['valid']), 'row'),
        ];
    }

    protected function submitRoster(string $draft, array $approvedRows, array $reviewedRows = [], ?int $presidentRow = null): TestResponse
    {
        return $this->post('/admin/associations', [
            'draft' => $draft,
            'selection' => $this->selectionPayload($approvedRows, $reviewedRows, $presidentRow),
        ]);
    }

    protected function selectionPayload(array $approvedRows, array $reviewedRows, ?int $presidentRow): string
    {
        return json_encode([
            'approved_rows' => $approvedRows,
            'reviewed_rows' => $reviewedRows,
            'president_row' => $presidentRow,
        ], JSON_THROW_ON_ERROR);
    }

    protected function roster(int $count = 15): array
    {
        $rows = [];
        foreach (range(1, $count) as $number) {
            $rows[] = [
                'first_name' => 'Member'.$number, 'middle_name' => '', 'last_name' => 'Surname'.$number,
                'rsbsa_number' => str_pad((string) $number, 10, '0', STR_PAD_LEFT), 'fishr_number' => '',
                'birth_date' => '1990-01-01',
            ];
        }

        return $rows;
    }

    protected function csv(array $rows, ?array $header = null): UploadedFile
    {
        $stream = fopen('php://temp', 'w+');
        $header ??= array_keys(AssociationRosterService::COLUMNS);
        fputcsv($stream, $header, ',', '"', '');
        foreach ($rows as $row) {
            fputcsv($stream, array_map(fn (string $column) => $row[$column] ?? '', $header), ',', '"', '');
        }
        rewind($stream);
        $content = stream_get_contents($stream);
        fclose($stream);

        return UploadedFile::fake()->createWithContent('members.csv', $content);
    }

    protected function assertNothingEstablished(): void
    {
        $this->assertDatabaseCount('associations', 0);
        $this->assertDatabaseCount('field_assignments', 0);
        $this->assertDatabaseCount('memberships', 0);
        $this->assertDatabaseCount('officer_terms', 0);
    }
}
