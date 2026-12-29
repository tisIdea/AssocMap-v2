<?php

namespace App\Http\Controllers;

use App\Http\Requests\AuditLogFilterRequest;
use App\Services\AuditLogQuery;
use App\Services\AuditRecorder;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use RuntimeException;

// Builds a bounded private export before recording that it was prepared.
final class AdminAuditExportController extends Controller
{
    private const LIMIT = 5000;

    public function __invoke(AuditLogFilterRequest $request, AuditLogQuery $query, AuditRecorder $audit): Response
    {
        $entries = $query->filtered($request->validated())->limit(self::LIMIT + 1)->get();
        if ($entries->count() > self::LIMIT) {
            throw ValidationException::withMessages(['export' => 'Too many entries to export. Narrow the filters to 5,000 entries or fewer.']);
        }
        $file = fopen('php://temp', 'w+');
        if ($file === false) {
            throw new RuntimeException('Could not prepare audit export.');
        }
        try {
            $this->writeRow($file, ['Date and time (Asia/Manila)', 'User', 'Role', 'Action', 'Record type', 'Record ID', 'Outcome']);
            foreach ($entries as $entry) {
                $this->writeRow($file, [
                    Carbon::parse($entry->occurred_at, 'UTC')->timezone('Asia/Manila')->format('Y-m-d H:i:s'),
                    $entry->actor_name ?? 'System or unknown', $entry->actor_role ?? '', $entry->action,
                    $entry->subject_type ?? '', $entry->subject_id ?? '', $entry->outcome,
                ]);
            }
            rewind($file);
            $csv = stream_get_contents($file);
            if ($csv === false) {
                throw new RuntimeException('Could not read audit export.');
            }
        } finally {
            fclose($file);
        }

        // This event means the file was prepared, not that a browser saved it.
        $audit->record('audit.exported', actor: $request->user());

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="audit-log.csv"',
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function writeRow($file, array $values): void
    {
        // Spreadsheet applications can evaluate formulas after leading whitespace or controls.
        $cells = array_map(function ($value): string {
            $value = (string) $value;

            return preg_match('/\A(?:[\t\r\n]|[\x00-\x20]*[=+\-@])/u', $value) ? "'".$value : $value;
        }, $values);
        if (fputcsv($file, $cells, ',', '"', '') === false) {
            throw new RuntimeException('Could not write audit export.');
        }
    }
}
