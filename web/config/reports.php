<?php

return [
    'types' => [
        'comprehensive' => 'Comprehensive SAAD Report',
        'production' => 'Production and Harvest',
        'sales' => 'Sales and Revenue',
        'portfolio' => 'Project Portfolio',
        'commodity' => 'Commodity Performance',
        'delivery' => 'Delivery Accomplishment',
        'visits' => 'Monitoring Visits',
        'issues' => 'Issues and Corrective Actions',
        'coverage' => 'Geographic Coverage',
        'followup' => 'Needs Follow-up',
    ],
    'formats' => ['pdf', 'xlsx'],
    'python' => env('ASSOCMAP_REPORTING_PYTHON', '/app/.reporting-venv/bin/python'),
];
