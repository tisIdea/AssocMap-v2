<?php

return [
    'admin' => [
        'Overview' => [
            ['Dashboard', 'layout-dashboard', 'admin'],
        ],
        'Areas & Associations' => [
            ['Area Management', 'map-pin', 'admin.areas.index', 'admin.areas.*'],
            ['Associations', 'building', 'admin.associations.index', ['admin.associations.*', 'admin.workspace.members']],
            ['Member Applications', 'users', 'admin.workspace.member-applications'],
        ],
        'Projects & Activities' => [
            ['Projects', 'folder-kanban', 'admin.projects.index', ['admin.projects.*', 'admin.workspace.trainings', 'admin.workspace.program-activities', 'gis.*']],
            ['Schedules', 'calendar', 'admin.workspace.schedules'],
            ['Timeline', 'layers', 'admin.workspace.timeline'],
        ],
        'Monitoring' => [
            ['Project Monitoring', 'clipboard-check', 'admin.workspace.monitoring', ['admin.workspace.monitoring', 'projects.production', 'admin.commodities.*']],
            ['Issues', 'bell', 'admin.workspace.issues', ['admin.workspace.issues', 'projects.issues.index']],
            ['Project Map', 'map-pinned', 'project-map.index', 'project-map.*'],
        ],
        'Insights' => [
            ['Reports & Analytics', 'chart', 'admin.workspace.reports'],
        ],
        'Administration' => [
            ['System Users', 'user', 'admin.workspace.users', ['admin.workspace.users', 'admin.invitations.*']],
            ['Membership Claims', 'users-round', 'admin.claims.index', 'admin.claims.*'],
            ['Audit Log', 'receipt', 'admin.workspace.audit-log'],
        ],
    ],
    'field-officer' => [
        'Overview' => [
            ['Dashboard', 'layout-dashboard', 'field-officer.index'],
        ],
        'Areas & Associations' => [
            ['Assigned Associations', 'building', 'field-officer.associations.index', ['field-officer.associations.index', 'field-officer.workspace.association-officers', 'field-officer.workspace.members']],
            ['Member Applications', 'users', 'field-officer.workspace.member-applications', ['field-officer.workspace.member-applications', 'membership-applications.index']],
        ],
        'Projects & Activities' => [
            ['Projects', 'folder-kanban', 'field-officer.workspace.projects', ['field-officer.workspace.projects', 'field-officer.projects.show', 'field-officer.workspace.trainings', 'field-officer.workspace.program-activities', 'gis.*']],
            ['Schedules', 'calendar', 'field-officer.workspace.schedules', ['field-officer.workspace.schedules', 'field-officer.projects.schedule']],
            ['Timeline', 'layers', 'field-officer.workspace.timeline'],
        ],
        'Monitoring' => [
            ['Project Monitoring', 'clipboard-check', 'field-officer.workspace.monitoring', ['field-officer.workspace.monitoring', 'projects.production']],
            ['Issues', 'bell', 'field-officer.workspace.issues', ['field-officer.workspace.issues', 'projects.issues.index']],
            ['Project Map', 'map-pinned', 'project-map.index', 'project-map.*'],
        ],
        'Insights' => [
            ['Reports & Analytics', 'chart', 'field-officer.workspace.reports'],
        ],
    ],
    'member' => [
        'Overview' => [
            ['Dashboard', 'layout-dashboard', 'member.index', ['member.index', 'member.associations.show']],
        ],
        'Areas & Associations' => [
            ['Member Applications', 'users', 'member.workspace.member-applications', ['member.workspace.member-applications', 'membership-applications.index']],
        ],
        'Projects & Activities' => [
            ['Projects', 'folder-kanban', 'member.workspace.projects', ['member.workspace.projects', 'member.workspace.trainings', 'member.workspace.program-activities', 'member.training-attendance', 'member.activities']],
            ['Schedules', 'calendar', 'member.workspace.schedules', ['member.workspace.schedules', 'member.meetings']],
            ['Timeline', 'layers', 'member.workspace.timeline'],
        ],
        'Monitoring' => [
            ['Project Monitoring', 'clipboard-check', 'member.workspace.monitoring', ['member.workspace.monitoring', 'projects.production']],
            ['Issues', 'bell', 'member.workspace.issues', ['member.workspace.issues', 'projects.issues.index']],
            ['Project Map', 'map-pinned', 'member.workspace.gis'],
        ],
        'Insights' => [
            ['Reports & Analytics', 'chart', 'member.workspace.reports'],
        ],
    ],
];
