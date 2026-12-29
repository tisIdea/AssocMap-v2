<?php

use App\Models\ProjectInputCategory;

return [
    'approval_extraction' => [
        'java' => env('APPROVAL_PDF_JAVA', 'java'),
        'jar' => env('APPROVAL_PDF_OPENDATALOADER_JAR'),
        'timeout' => (int) env('APPROVAL_PDF_TIMEOUT', 30),
        'max_json_bytes' => (int) env('APPROVAL_PDF_MAX_JSON_BYTES', 4 * 1024 * 1024),
    ],
    'harvest_due_soon_days' => null,
    'evidence_max_kb' => 5120,
    'training_writes_enabled' => env('PROJECT_TRAINING_WRITES_ENABLED', false) === true,
    'preparation_expenses' => [
        'preparation' => ProjectInputCategory::InstallationMaterial->value,
        'purchase' => ProjectInputCategory::StockingMaterial->value,
    ],
    'unit_types' => [
        'cage culture' => ['cage'],
        'pond culture' => ['pond'],
    ],
    // Keep the approved system and its original unit type intact.
    'measurement_systems' => [
        'cage culture' => 'cage', 'fish cage' => 'cage', 'floating cage' => 'cage', 'floating cages' => 'cage',
        'pond culture' => 'pond', 'fishpond' => 'pond',
        'seaweed line cultivation' => 'lines', 'line culture' => 'lines', 'longline' => 'lines',
    ],
    'graduation_thresholds' => [
        'self_funded_share_percent' => null,
    ],
];
