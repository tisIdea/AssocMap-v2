<?php

use App\Services\ReportingPreview\Analytics;
use App\Services\ReportingPreview\Fixture;

// A standalone CLI command: never boot Laravel or read its database configuration.
require dirname(__DIR__).'/vendor/autoload.php';

Fixture::seed();
$data = (new Analytics)->data([]);
echo "Synthetic reporting preview database seeded.\n";
echo json_encode($data['metrics'], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR).PHP_EOL;
