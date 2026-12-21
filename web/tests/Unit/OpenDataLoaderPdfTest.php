<?php

namespace Tests\Unit;

use App\Services\Project\ApprovalAssociationReview;
use App\Services\ProjectApprovalExtraction;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Process;
use Symfony\Component\HttpFoundation\File\File;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process as SymfonyProcess;
use Tests\TestCase;

final class OpenDataLoaderPdfTest extends TestCase
{
    public function test_invalid_or_oversize_pdf_and_missing_runtime_never_start_a_process(): void
    {
        Process::fake()->preventStrayProcesses();
        $extractor = new ProjectApprovalExtraction;
        $this->assertSame(['invalid_pdf'], $extractor->extractForReview(new File(__FILE__))['warnings']);
        $large = UploadedFile::fake()->create('over-limit.pdf', 10_241, 'application/pdf');
        $this->assertSame(['invalid_pdf'], $extractor->extractForReview($large)['warnings']);
        config(['project-workflow.approval_extraction.jar' => null]);
        $this->assertSame(['runtime_unavailable'], $extractor->extractForReview($this->fixture())['warnings']);
        $this->configureFakeRuntime();
        config(['project-workflow.approval_extraction.java' => 'assocmap-deliberately-missing-java']);
        $this->assertSame(['runtime_unavailable'], $extractor->extractForReview($this->fixture())['warnings']);
        Process::assertNothingRan();
    }

    public function test_private_temporary_files_are_removed_after_success_timeout_and_failure(): void
    {
        $this->configureFakeRuntime();
        $extractor = new ProjectApprovalExtraction;
        $source = $this->fixture();
        $original = hash_file('sha256', $source->getPathname());
        $outcomes = [
            'valid' => 'unsupported_document_layout',
            'timeout' => 'extraction_timed_out',
            'process-error' => 'pdf_unreadable',
            'no-output' => 'pdf_unreadable',
            'empty' => 'empty_extraction',
            'large' => 'output_limit_exceeded',
            'invalid-json' => 'invalid_extraction_json',
        ];
        foreach ($outcomes as $outcome => $warning) {
            $directory = null;
            Process::fake(function ($process) use ($outcome, &$directory) {
                $directory = $process->path;
                $this->assertStringStartsWith(storage_path('app/private/approval-extraction-'), $directory);
                $this->assertIsArray($process->command);
                $this->assertContains('source.pdf', $process->command);
                $this->assertFileExists($directory.'/source.pdf');
                $data = match ($outcome) {
                    'valid' => '{"number of pages":1,"kids":[{"type":"paragraph","page number":1,"content":"Synthetic correspondence"}]}',
                    'large' => str_repeat(' ', 1025),
                    'empty' => '',
                    default => '{',
                };
                if ($outcome !== 'no-output') {
                    file_put_contents($directory.'/source.json', $data);
                }
                if ($outcome === 'timeout') {
                    throw new ProcessTimedOutException(new SymfonyProcess($process->command), ProcessTimedOutException::TYPE_GENERAL);
                }

                return Process::result(errorOutput: 'Synthetic diagnostic for private source', exitCode: $outcome === 'process-error' ? 1 : 0);
            });
            $this->assertSame([$warning], $extractor->extractForReview($source)['warnings'], $outcome);
            $this->assertDirectoryDoesNotExist($directory, $outcome);
        }
        $this->assertSame($original, hash_file('sha256', $source->getPathname()));
    }

    public function test_real_opendataloader_extraction_of_cebu_proposal(): void
    {
        $jar = getenv('APPROVAL_PDF_TEST_JAR');
        if ($jar === false || $jar === '') {
            $this->markTestSkipped('Set APPROVAL_PDF_TEST_JAR to run OpenDataLoader PDF 2.6.0.');
        }
        $this->assertFileExists($jar);
        config([
            'project-workflow.approval_extraction.jar' => $jar,
            'project-workflow.approval_extraction.java' => getenv('APPROVAL_PDF_TEST_JAVA') ?: 'java',
        ]);
        $source = $this->fixture();
        $original = hash_file('sha256', $source->getPathname());
        $before = glob(storage_path('app/private/approval-extraction-*'));
        $started = hrtime(true);
        $document = (new ProjectApprovalExtraction)->extractForReview($source);
        fwrite(STDERR, sprintf("\nReal OpenDataLoader PHP extraction: %.3f s\n", (hrtime(true) - $started) / 1e9));

        $this->assertSame('suggestions_available', $document['status'], implode(', ', $document['warnings']));
        $this->assertSame($before, glob(storage_path('app/private/approval-extraction-*')));
        $this->assertSame($original, hash_file('sha256', $source->getPathname()));
        $this->assertSame('TEST-CEB-2026-001', $document['metadata']['reference_number']);
        $this->assertSame(2026, $document['metadata']['program_year']);
        $this->assertSame('2026-06-15', $document['metadata']['issue_date']);
        $this->assertSame('BFAR 7 – SAAD PHASE II PROGRAM', $document['metadata']['funding_agency']);
        $this->assertSame('8373300.00', $document['metadata']['planned_budget']);
        $this->assertSame('8373300.00', $document['financial_summary_budget']);
        $this->assertStringContainsString('GARUNGAN PRODUCTION', $document['metadata']['project_title']);
        $this->assertStringContainsString('Province of Cebu', $document['metadata']['proponents']);
        $this->assertSame(7, $document['pages']);
        $this->assertSame(12, $document['tables_detected']);
        $this->assertCount(18, $document['beneficiaries']);
        $this->assertEqualsCanonicalizing([
            'description', 'activities', 'budget', 'financial_summary', 'beneficiaries', 'approval_record',
            'bill_of_materials', 'production_costs', 'allocation_schedules',
        ], array_keys($document['sections']));
        $this->assertSame([6], $document['sections']['allocation_schedules']);
        $this->assertSame(['A', 'B', 'C', 'D', 'E', 'F', 'G'], array_keys($document['components']));
        $components = $document['components'];
        $this->assertSame(['4.000', '4.000', '9.000', '13.000', '2.000', '1.000', '2.000'], array_column($components, 'document_units'));
        $this->assertSame(['32000.000', '72000.000'], [$components['B']['schedule_totals']['fingerlings'], $components['C']['schedule_totals']['fingerlings']]);
        $this->assertSame(['Siganid', 'Garungan'], [$components['F']['unsupported_commodity'], $components['G']['unsupported_commodity']]);
        $reviewer = new ApprovalAssociationReview;
        $scope = [['id' => 'cfa', 'name' => 'Coastal Fisherfolk Association']];
        $review = $reviewer->forAssociation($document, $scope, 'cfa');
        $this->assertSame(['id' => 'cfa', 'name' => 'Coastal Fisherfolk Association', 'match_status' => 'exact_name', 'acronym' => 'CFA'], $review['association']);
        $this->assertCount(1, $review['projects']);
        $project = $review['projects'][0];
        $this->assertSame(['A', 'B', 'D'], array_column($project['components'], 'id'));
        $this->assertSame(['Milkfish', 'Cage culture', '6 months', '1.000'], [
            $project['commodity'], $project['production_system'], $project['project_duration'], $project['target_units'],
        ]);
        $this->assertSame('Milkfish culture in a modular HDPE cage', $project['project_name']);
        $this->assertSame([], $project['missing_fields']);
        $this->assertSame([], $project['warnings']);
        $lines = $project['lines'];
        $this->assertSame(['1.000', '8500.000', '8.000', '16.000', '29.000', '93.000', '45.000', '10.000', '10.000', '1.000', '8.000'], array_column($lines, 'quantity'));
        $this->assertSame(['unit', 'pcs', 'bags', 'bags', 'bags', 'bags', 'bags', 'boxes', 'boxes', 'unit', 'unit'], array_column($lines, 'unit'));
        $this->assertSame([[2], ...array_fill(0, 10, [6])], array_column($lines, 'source_pages'));
        $this->assertSame(['installation_material', 'stocking_material', ...array_fill(0, 5, 'feed'), ...array_fill(0, 4, 'harvest_material')], array_column($lines, 'category'));
        $this->assertTrue($lines[1]['free_of_charge']);
        $this->assertSame(['status' => 'association_unavailable'], $reviewer->forAssociation($document, $scope, 'coral'));
        $serialized = json_encode($review, JSON_THROW_ON_ERROR);
        foreach (['Coral Reach', 'Pebble Inlet', 'Siganid', 'Garungan', '8000.000', '32000.000', '72000.000', '8373300', '7500.000', 'budget_lines', 'author', 'approved'] as $foreign) {
            $this->assertStringNotContainsString($foreign, $serialized);
        }
        $coral = $reviewer->forAssociation($document, [['id' => 'coral', 'name' => 'Coral Reach Fishers Association']], 'coral');
        $this->assertSame(['A', 'B', 'D'], array_column($coral['projects'][0]['components'], 'id'));
        $this->assertSame('7500.000', $coral['projects'][0]['lines'][1]['quantity']);
        $this->assertStringNotContainsString('8500.000', json_encode($coral, JSON_THROW_ON_ERROR));
    }

    private function fixture(): File
    {
        return new File(dirname(__DIR__, 3).'/docs/testing/AssocMap_Cebu_Project_Proposal_Synthetic.pdf');
    }

    private function configureFakeRuntime(): void
    {
        config([
            'project-workflow.approval_extraction.java' => PHP_BINARY,
            'project-workflow.approval_extraction.jar' => __FILE__,
            'project-workflow.approval_extraction.max_json_bytes' => 1024,
        ]);
    }
}
