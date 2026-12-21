<?php

namespace App\Services;

use App\Services\Project\ApprovalDocumentParser;
use App\Services\Project\OpenDataLoaderPdf;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Process;
use LogicException;
use RuntimeException;
use Symfony\Component\HttpFoundation\File\File;

class ProjectApprovalExtraction
{
    public const COMMODITIES = ['Milkfish', 'Tilapia', 'Seaweed'];

    /** Internal document-wide suggestions. Serialize only an authorized review projection. */
    public function extractForReview(File $pdf): array
    {
        $extraction = (new OpenDataLoaderPdf)->extract($pdf);

        return isset($extraction['json'])
            ? (new ApprovalDocumentParser)->parse($extraction['json'])
            : $extraction;
    }

    public function extract(UploadedFile $pdf): array
    {
        $output = tempnam(sys_get_temp_dir(), 'assocmap-pdf-');
        if ($output === false) {
            return [];
        }

        try {
            $result = Process::timeout(8)->quietly()->run([
                'pdftotext', '-layout', '-enc', 'UTF-8', '-f', '1', '-l', '20', $pdf->getPathname(), $output,
            ]);
            $text = $result->successful() ? file_get_contents($output, length: 250_000) : false;

            return is_string($text) && mb_check_encoding($text, 'UTF-8') ? $this->parse($text) : [];
        } catch (RuntimeException|LogicException) {
            return [];
        } finally {
            if (is_file($output)) {
                unlink($output);
            }
        }
    }

    public function parse(string $text): array
    {
        $lines = preg_split('/\R/u', $text) ?: [];
        $name = $this->label($lines, 'project\s+(?:name|title)|title\s+of\s+(?:the\s+)?project', 255);
        $commodity = $this->label($lines, 'commodity|species', 100) ?? $name ?? '';
        $matches = array_values(array_filter(self::COMMODITIES, fn ($value) => preg_match('/\b'.$value.'\b/i', $commodity)));
        $system = $this->label($lines, 'production\s+system|culture\s+system', 100);
        $duration = $this->label($lines, '(?:estimated\s+)?delivery\s+(?:duration|period|time)', 100);
        $projectDuration = $this->label($lines, '(?:overall\s+)?project\s+(?:duration|period)', 100);
        preg_match('/\b(?:within\s+)?\d+\s*(?:[-–]\s*\d+\s*)?(?:(?:calendar|working)\s+)?(?:hours?|days?|weeks?|months?)\b/i', $duration ?? '', $period);

        return [
            'project_name' => $name,
            'project_acronym' => $this->label($lines, '(?:project\s+)?acronym', 50),
            'commodity' => count($matches) === 1 ? $matches[0] : null,
            'production_system' => $system !== null && ! preg_match('/[,;\/]|\s+(?:and|or)\s+/i', $system) ? $system : null,
            'estimated_delivery_duration' => $period[0] ?? null,
            'project_duration' => preg_match('/^\d{1,4}\s+(?:calendar\s+)?(?:days?|weeks?|months?|years?)$/i', $projectDuration ?? '') ? $projectDuration : null,
            'planned_inputs' => $this->inputs($lines),
        ];
    }

    private function label(array $lines, string $labels, int $limit): ?string
    {
        foreach ($lines as $index => $line) {
            if (! preg_match('/^\s*(?:'.$labels.')\s*(?::|[ \t]{2,})\s*(.*?)\s*$/iu', $line, $matches)) {
                continue;
            }

            $value = $this->cells($matches[1] ?: ($lines[$index + 1] ?? ''))[0] ?? '';
            if ($value === '' || mb_strlen($value) > $limit) {
                continue;
            }
            if (! preg_match('/₱|\b(?:PHP|PhP)\s*[\d,]/u', $value)) {
                return $value;
            }
        }

        return null;
    }

    private function inputs(array $lines): array
    {
        $inputs = [];
        $columns = [];
        foreach ($lines as $line) {
            $cells = $this->cells($line);
            $header = $this->columns($cells);
            if ($header !== []) {
                $columns = $header;

                continue;
            }
            if ($columns === []) {
                continue;
            }
            if (preg_match('/^\s*(?:grand\s+total|sub\s*total|total(?:\s+amount)?)(?:\s|:|$)/i', $line)) {
                $columns = [];

                continue;
            }
            $input = $this->inputFromCells($cells, $columns);
            if ($input === null) {
                continue;
            }

            $inputs[] = $input;
            if (count($inputs) === 50) {
                break;
            }
        }

        return $inputs;
    }

    private function inputFromCells(array $cells, array $columns): ?array
    {
        $item = $cells[$columns['item']] ?? '';
        if ($item === '' || mb_strlen($item) > 150) {
            return null;
        }
        if (preg_match('/₱|\bPHP\s*[\d,]/iu', $item)) {
            return null;
        }

        $unit = $cells[$columns['unit']] ?? '';
        if (! preg_match('/^[\pL]+[\pL\d .\/-]{0,49}$/u', $unit)) {
            return null;
        }

        $quantity = str_replace(',', '', $cells[$columns['quantity']] ?? '');
        if (! preg_match('/^\d{1,12}(?:\.\d{1,2})?$/', $quantity) || (float) $quantity <= 0) {
            return null;
        }

        return ['item' => $item, 'quantity' => $quantity, 'unit' => $unit, 'stock_type' => $this->stockType($item)];
    }

    private function cells(string $line): array
    {
        return preg_split('/\s*\|\s*|[ \t]{2,}|\t+/u', trim($line)) ?: [];
    }

    private function columns(array $cells): array
    {
        $columns = [];
        foreach ($cells as $index => $cell) {
            $name = match (strtolower($cell)) {
                'item', 'item description', 'description', 'particulars', 'input', 'inputs' => 'item',
                'qty', 'qty.', 'quantity' => 'quantity',
                'unit', 'units', 'uom', 'unit of measure' => 'unit',
                default => null,
            };
            if ($name !== null) {
                $columns[$name] = $index;
            }
        }

        return count($columns) === 3 ? $columns : [];
    }

    private function stockType(string $item): ?string
    {
        return match (true) {
            preg_match('/\bfingerlings?\b/i', $item) === 1 => StockingMaterial::Fingerlings->value,
            preg_match('/\b(?:propagules?|seaweed\s+seedlings?)\b/i', $item) === 1 => StockingMaterial::SeaweedPropagules->value,
            default => null,
        };
    }
}
