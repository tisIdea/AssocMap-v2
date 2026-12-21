<?php

namespace App\Services\Project;

use JsonException;
use UnexpectedValueException;

final class OpenDataLoaderLayout
{
    public function decode(string $json): array
    {
        $document = json_decode($json, true, 48, JSON_THROW_ON_ERROR);
        $pages = $document['number of pages'] ?? null;
        if (! is_int($pages) || $pages < 1 || ! $this->list($document['kids'] ?? null)) {
            throw new JsonException('Invalid document structure.');
        }
        if ($pages > 100) {
            throw new UnexpectedValueException('Document page limit exceeded.');
        }

        $blocks = [];
        $this->append($document['kids'], $pages, $blocks);

        return ['pages' => $pages, 'blocks' => $blocks];
    }

    private function append(array $elements, int $pages, array &$blocks): void
    {
        foreach ($elements as $element) {
            $type = $element['type'] ?? null;
            $page = $element['page number'] ?? null;
            if (! is_string($type) || ! is_int($page) || $page < 1 || $page > $pages) {
                throw new JsonException('Invalid document element.');
            }
            if ($type === 'table') {
                $blocks[] = ['page' => $page, 'rows' => $this->rows($element)];

                continue;
            }
            if (isset($element['content'])) {
                if (! is_string($element['content'])) {
                    throw new JsonException('Invalid element text.');
                }
                if (! ($element['hidden text'] ?? false) && trim($element['content']) !== '') {
                    $blocks[] = ['page' => $page, 'text' => $element['content']];
                }
            }
            foreach (['list items', 'kids'] as $childKey) {
                if (array_key_exists($childKey, $element)) {
                    if (! $this->list($element[$childKey])) {
                        throw new JsonException('Invalid document children.');
                    }
                    $this->append($element[$childKey], $pages, $blocks);
                }
            }
        }
    }

    private function rows(array $table): array
    {
        $columns = $table['number of columns'] ?? null;
        if (! is_int($columns) || $columns < 1 || $columns > 50 || ! $this->list($table['rows'] ?? null)
            || count($table['rows']) !== ($table['number of rows'] ?? null)) {
            throw new JsonException('Invalid table structure.');
        }

        $rows = [];
        foreach ($table['rows'] as $row) {
            if (($row['type'] ?? null) !== 'table row' || ! $this->list($row['cells'] ?? null)) {
                throw new JsonException('Invalid table row.');
            }
            $values = [];
            $heading = null;
            foreach ($row['cells'] as $cell) {
                $column = $cell['column number'] ?? null;
                $span = $cell['column span'] ?? null;
                $rowSpan = $cell['row span'] ?? null;
                if (($cell['type'] ?? null) !== 'table cell' || ! is_int($column) || ! is_int($span)
                    || ! is_int($rowSpan) || $column < 1 || $span < 1 || $rowSpan < 1 || $column + $span - 1 > $columns
                    || isset($values[$column]) || ! $this->list($cell['kids'] ?? null)) {
                    throw new JsonException('Invalid table cell.');
                }
                $content = $this->cellText($cell['kids']);
                if ($span === $columns && $columns > 1) {
                    $heading = $content;
                }
                // A merged data cell cannot establish which column or row owns a value.
                $values[$column] = $span === 1 && $rowSpan === 1 ? $content : '';
            }
            $rows[] = ['cells' => $values, 'heading' => $heading];
        }

        return $rows;
    }

    private function cellText(array $elements): string
    {
        $parts = [];
        foreach ($elements as $element) {
            if (! is_array($element) || (isset($element['content']) && ! is_string($element['content']))) {
                throw new JsonException('Invalid cell content.');
            }
            if (isset($element['content']) && ! ($element['hidden text'] ?? false)) {
                $parts[] = $element['content'];
            } elseif (isset($element['kids']) && $this->list($element['kids'])) {
                $parts[] = $this->cellText($element['kids']);
            }
        }

        return trim(preg_replace('/\s+/u', ' ', implode(' ', $parts)));
    }

    private function list(mixed $items): bool
    {
        return is_array($items) && array_is_list($items);
    }
}
