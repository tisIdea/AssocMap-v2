<?php

namespace App\Services\ReportingPreview;

use JsonException;
use RuntimeException;

final class PredictionEvaluation
{
    private const VERSION = 'assocmap.preview.prediction.v2';

    public function demoVerified(): bool
    {
        try {
            $output = (new PythonRuntime)->run('prediction_demo.py', []);
            $result = json_decode($output, true, 32, JSON_THROW_ON_ERROR);
        } catch (RuntimeException|JsonException) {
            return false;
        }

        return ($result['version'] ?? null) === 'assocmap.prediction.demo.v2'
            && ($result['source'] ?? null) === 'synthetic'
            && ($result['status'] ?? null) === 'reload_verified';
    }

    public function run(array $rows): array
    {
        try {
            $output = (new PythonRuntime)->run('prediction.py', [
                'version' => self::VERSION, 'source' => 'synthetic', 'rows' => $rows,
            ]);
            $result = json_decode($output, true, 32, JSON_THROW_ON_ERROR);
        } catch (RuntimeException|JsonException) {
            return [];
        }

        if (($result['version'] ?? null) !== self::VERSION || ($result['source'] ?? null) !== 'synthetic'
            || ! is_array($result['models'] ?? null)) {
            return [];
        }

        return $result['models'];
    }
}
