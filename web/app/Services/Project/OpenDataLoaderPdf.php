<?php

namespace App\Services\Project;

use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Support\Facades\File as Files;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Number;
use Illuminate\Support\Str;
use LogicException;
use RuntimeException;
use Symfony\Component\HttpFoundation\File\File;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Process\ExecutableFinder;

final class OpenDataLoaderPdf
{
    private const MAX_PDF_BYTES = 10 * 1024 * 1024;

    public function extract(File $pdf): array
    {
        $source = $pdf->getRealPath();
        if (($pdf instanceof UploadedFile && ! $pdf->isValid()) || $source === false
            || ! is_file($source) || ! is_readable($source)) {
            return self::manualReview('invalid_pdf');
        }

        $size = @filesize($source);
        if ($size === false || $size < 5 || $size > self::MAX_PDF_BYTES
            || @file_get_contents($source, length: 5) !== '%PDF-'
            || @(new \finfo(FILEINFO_MIME_TYPE))->file($source) !== 'application/pdf') {
            return self::manualReview('invalid_pdf');
        }

        $java = config('project-workflow.approval_extraction.java');
        $jar = config('project-workflow.approval_extraction.jar');
        if (is_string($java) && $java !== '' && ! strpbrk($java, '/\\')) {
            $java = (new ExecutableFinder)->find($java);
        }
        $jar = is_string($jar) && $jar !== '' ? realpath($jar) : false;
        if (! is_string($java) || ! is_file($java) || ! is_executable($java)
            || $jar === false || ! is_file($jar) || ! is_readable($jar)) {
            return self::manualReview('runtime_unavailable');
        }

        $directory = storage_path('app/private/approval-extraction-'.Str::uuid());
        if (! @mkdir($directory, 0700)) {
            return self::manualReview('temporary_storage_unavailable');
        }

        try {
            if (! @copy($source, $directory.'/source.pdf')) {
                return self::manualReview('temporary_storage_unavailable');
            }

            return $this->convert($java, $jar, $directory);
        } catch (ProcessTimedOutException) {
            return self::manualReview('extraction_timed_out');
        } catch (RuntimeException|LogicException) {
            return self::manualReview('extraction_failed');
        } finally {
            if (! Files::deleteDirectory($directory)) {
                logger()->warning('Temporary approval extraction cleanup failed.');
            }
        }
    }

    private function convert(string $java, string $jar, string $directory): array
    {
        // Launch the JVM directly so Laravel's timeout stops the converter itself.
        $result = Process::path($directory)
            ->timeout(Number::clamp((int) config('project-workflow.approval_extraction.timeout'), 1, 120))
            ->quietly()
            ->run([
                $java, '-Xmx256m', '-Djava.io.tmpdir='.$directory, '-jar', $jar, 'source.pdf',
                '--output-dir', '.', '--format', 'json', '--keep-line-breaks', '--image-output', 'off',
                '--threads', '1', '--hybrid', 'off', '--quiet',
            ]);
        if ($result->failed()) {
            return self::manualReview(in_array($result->exitCode(), [126, 127, 9009], true)
                ? 'runtime_unavailable' : 'pdf_unreadable');
        }

        $output = $directory.'/source.json';
        if (! is_file($output) || is_link($output)) {
            return self::manualReview('pdf_unreadable');
        }

        $limit = Number::clamp((int) config('project-workflow.approval_extraction.max_json_bytes'), 1024, 8 * 1024 * 1024);
        $json = @file_get_contents($output, length: $limit + 1);
        if ($json === false || $json === '') {
            return self::manualReview('empty_extraction');
        }

        return strlen($json) <= $limit ? ['json' => $json] : self::manualReview('output_limit_exceeded');
    }

    public static function manualReview(string $reason): array
    {
        return ['status' => 'manual_review', 'warnings' => [$reason]];
    }
}
