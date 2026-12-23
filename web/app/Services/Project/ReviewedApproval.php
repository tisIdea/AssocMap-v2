<?php

namespace App\Services\Project;

use App\Models\Association;
use App\Models\Commodity;
use App\Models\Project;
use App\Models\ProjectInputCategory;
use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class ReviewedApproval
{
    use WorkflowContext;

    public function __construct(private ApprovalImport $import) {}

    public function confirm(User $actor, Association $association, array $review, array $selection, array $data): Project
    {
        $suggestion = $this->suggestion($actor, $selection, $data);
        $metadata = $selection['document'] ?? [];
        $system = $this->text($data['production_system'], 'production system', 100);
        $note = $this->projectNote($data, $metadata, $suggestion, $system);
        $commodity = Commodity::query()->where('name', $data['commodity'])->first();
        if ($commodity === null) {
            $this->invalid('commodity', 'Select a supported commodity available in the catalog.');
        }
        $lines = $this->lines($data['lines'], $suggestion['lines'] ?? [], $data['commodity']);
        $components = array_column($suggestion['components'] ?? [], 'id');
        sort($components);
        $group = $suggestion === null ? null : implode('+', $components);

        return $this->import->importPrivate($actor, $association, $commodity, $review['source'], [
            'approved' => true,
            'project_name' => $data['project_name'],
            'production_system' => $suggestion !== null && strcasecmp($system, $suggestion['production_system'] ?? '') === 0
                ? $suggestion['production_system'] : $system,
            'production_unit' => config('project-workflow.unit_types')[mb_strtolower($system)][0] ?? null,
            'project_duration' => $data['project_duration'],
            'target_units' => (string) $data['target_units'],
            'program_year' => $data['program_year'],
            'issue_date' => $data['issue_date'],
            'reference_number' => $data['reference_number'] ?? null,
            'new_intervention_confirmed' => isset($data['new_intervention_confirmed']),
            'review_note' => $note,
            'source_group' => $group,
            'source_pages' => $suggestion['source_pages'] ?? [],
            'lines' => $lines,
        ] + array_intersect_key($data, ['expected_project_id' => true]), $review['association_id'] ?? $association->id);
    }

    private function suggestion(User $actor, array $selection, array $data): ?array
    {
        $projects = $selection['projects'] ?? [];
        if ($projects === []) {
            abort_unless($actor->can('manualApprovalReview', Project::class), 403,
                'An administrator must verify this approval manually.');

            return null;
        }

        $index = $data['project_index'] ?? (count($projects) === 1 ? 0 : null);
        if ($index === null || ! isset($projects[$index])) {
            $this->invalid('project_index', 'Select one project from the association review.');
        }

        $suggestion = $projects[$index];
        if ($suggestion['unsupported_commodities'] !== []) {
            $this->invalid('commodity', 'The source lists an unsupported commodity.');
        }
        if (count($projects) > 1) {
            $match = fn (array $project): bool => strcasecmp($project['commodity'] ?? '', $data['commodity']) === 0
                && strcasecmp($project['production_system'] ?? '', $data['production_system']) === 0;
            if (count(array_filter($projects, $match)) > 1 || ! $match($suggestion)) {
                $this->invalid('project_index', 'The schedules may overlap. Ask an administrator to reconcile the source before importing.');
            }
        }

        return $suggestion;
    }

    private function projectNote(array $data, array $metadata, ?array $suggestion, string $system): ?string
    {
        $note = $this->optionalText($data['review_note'] ?? null, 'review note', 1000);
        $project = [
            'project_name' => Str::squish($data['project_name']), 'commodity' => $data['commodity'],
            'production_system' => $system, 'project_duration' => $data['project_duration'],
            'target_units' => $this->quantity((string) $data['target_units']),
        ];
        $document = [
            'program_year' => (string) $data['program_year'], 'issue_date' => $data['issue_date'],
            'reference_number' => $data['reference_number'] ?? null,
        ];

        $changed = array_any($project, fn ($value, $key) => strcasecmp((string) $value, (string) ($suggestion[$key] ?? '')) !== 0)
            || array_any($document, fn ($value, $key) => (string) $value !== (string) ($metadata[$key] ?? ''));
        if ($changed && $note === null) {
            $this->invalid('review_note', 'Document where the manually entered or corrected project and approval details were verified.');
        }

        return $note;
    }

    private function lines(array $data, array $suggestions, string $commodity): array
    {
        $reviewed = [];
        $lines = [];
        foreach ($data as $position => $line) {
            $index = $line['suggestion_index'] ?? null;
            if ($index !== null && ! isset($suggestions[$index])) {
                $this->invalid("lines.{$position}.suggestion_index", 'Select a line from the current association project.');
            }
            if ($index !== null) {
                $reviewed[$index] = true;
            }
            $lines[] = $this->line($line, $suggestions[$index] ?? null, $position, $commodity);
        }
        if (count($reviewed) !== count($suggestions)) {
            $this->invalid('lines', 'Review every source line and resolve missing allocation details before confirming.');
        }

        return $lines;
    }

    private function line(array $line, ?array $suggestion, int $position, string $commodity): array
    {
        $field = "lines.{$position}";
        $item = $this->text($line['item'], 'item', 150);
        $unit = ApprovalAllocationTables::unit($line['unit']);
        $quantity = $this->quantity((string) $line['quantity']);
        $category = $line['category'];
        if ($unit === null || ! $this->compatible($item, $unit, $quantity, $category, $commodity)) {
            $this->invalid($field.'.unit', 'Use a unit and category compatible with this item and commodity.');
        }

        $changed = $suggestion === null || $suggestion['status'] !== 'documented' || $suggestion['item'] !== $item
            || $suggestion['quantity'] !== $quantity || $suggestion['unit'] !== $unit || $suggestion['category'] !== $category;
        $note = $this->optionalText($line['review_note'] ?? null, 'allocation review note', 1000);
        $reference = $this->optionalText($line['source_reference'] ?? null, 'allocation source reference', 150);
        if ($changed && ($note === null || $reference === null)) {
            $this->invalid($field.'.source_reference', 'For manual, corrected or unresolved quantities, identify the evidence for this association and explain the entry.');
        }

        $pages = $suggestion['source_pages'] ?? [];
        $source = $suggestion === null ? $reference : $suggestion['source_allocation'].' (p. '.implode(', ', $pages).')';

        return [
            'item' => $item, 'quantity' => $quantity, 'category' => $category, 'unit' => $unit,
            'source_allocation' => $this->text($source, 'source allocation', 150),
            'source_pages' => $pages, 'review_note' => $note, 'source_reference' => $reference,
        ];
    }

    private function compatible(string $item, string $unit, string $quantity, string $category, string $commodity): bool
    {
        $stock = ApprovalAllocationTables::itemKey($item);
        if ($category === ProjectInputCategory::StockingMaterial->value || in_array($stock, ['fingerlings', 'seaweed propagules'], true)) {
            if ($category !== ProjectInputCategory::StockingMaterial->value) {
                return false;
            }

            return $commodity === 'Seaweed'
                ? $stock === 'seaweed propagules' && ($unit === 'kg' || (in_array($unit, ['pcs', 'points', 'planting points', 'propagules'], true) && str_ends_with($quantity, '.000')))
                : $stock === 'fingerlings' && in_array($unit, ['pcs', 'fingerlings'], true) && str_ends_with($quantity, '.000');
        }

        $classified = ApprovalAllocationTables::line($item, $quantity, $unit, '', 0)['category'];
        if ($classified !== ProjectInputCategory::Other->value && $classified !== $category) {
            return false;
        }

        return match ($category) {
            ProjectInputCategory::Feed->value => in_array($unit, ['bags', 'kg', 'g', 'sacks', 'sets', 'boxes', 'packs', 'L'], true),
            default => ! in_array($unit, ['fingerlings', 'points', 'planting points', 'propagules'], true),
        };
    }

    private function optionalText(?string $value, string $label, int $max): ?string
    {
        return $value === null ? null : $this->text($value, $label, $max);
    }

    private function invalid(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
