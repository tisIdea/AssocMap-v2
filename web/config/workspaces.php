<?php

$associationWorkspaces = require __DIR__.'/workspaces-association.php';

return [
    'admin' => [
        '' => [
            ['Dashboard', 'layout-dashboard', 'admin'],
        ],
        'Area & Association' => [
            ['Area Management', 'map-pin', 'admin.areas.index', 'admin.areas.*'],
            ['Association Management', 'building', 'admin.associations.index', ['admin.associations.*', 'admin.workspace.members']],
            ['Membership Applications', 'users', 'admin.workspace.member-applications', ['admin.workspace.member-applications', 'admin.applications.*']],
        ],
        'Projects & Activities' => [
            ['Projects', 'folder-kanban', 'admin.projects.index', ['admin.projects.*', 'admin.workspace.trainings', 'admin.workspace.program-activities', 'admin.workspace.issues', 'projects.issues.index', 'projects.production', 'admin.commodities.*', 'gis.*']],
            ['Schedule', 'calendar', 'admin.workspace.schedules'],
            ['Timeline', 'trend', 'admin.workspace.timeline'],
        ],
        'Monitoring' => [
            ['Project Map', 'map', 'project-map.index', 'project-map.*'],
            ['Project Site Status', 'clipboard-check', 'admin.workspace.monitoring', ['admin.workspace.monitoring', 'projects.site-readiness']],
        ],
        'Insights' => [
            ['Reports and Analytics', 'chart', 'admin.workspace.reports'],
        ],
        'Administrator' => [
            ['System Users', 'user', 'admin.workspace.users', ['admin.workspace.users', 'admin.invitations.*']],
            ['Association Account Requests', 'users-round', 'admin.claims.index', 'admin.claims.*', 'claims'],
            ['Audit Log', 'receipt', 'admin.workspace.audit-log'],
        ],
    ],
    'field-officer' => [
        '' => [
            ['Dashboard', 'layout-dashboard', 'field-officer.index'],
        ],
        'Associations' => [
            ['Association Management', 'building', 'field-officer.associations.index', ['field-officer.associations.*', 'field-officer.workspace.association-officers', 'field-officer.workspace.members']],
            ['Membership Applications', 'users', 'field-officer.workspace.member-applications', ['field-officer.workspace.member-applications', 'membership-applications.*']],
        ],
        'Projects & Activities' => [
            ['Projects', 'folder-kanban', 'field-officer.workspace.projects', ['field-officer.workspace.projects', 'field-officer.projects.*', 'field-officer.workspace.trainings', 'field-officer.workspace.program-activities', 'field-officer.workspace.visits', 'field-officer.workspace.issues', 'projects.issues.*']],
            ['Schedule', 'calendar', 'field-officer.workspace.schedules'],
            ['Timeline', 'layers', 'field-officer.workspace.timeline'],
        ],
        'Monitoring' => [
            ['Project Map', 'map-pinned', 'project-map.index', ['project-map.*', 'gis.*']],
            ['Project Site Status', 'clipboard-check', 'field-officer.project-status.index', 'field-officer.project-status.*'],
        ],
        'Insights' => [
            ['Reports and Analytics', 'chart', 'field-officer.workspace.reports'],
        ],
    ],
] + $associationWorkspaces;
