<?php

$myAssociation = ['My Association', 'building', 'member.associations.show', ['member.index', 'member.legacy', 'member.associations.*']];
$applicants = ['Association Applicants', 'users', 'membership-applications.index', ['membership-applications.index', 'member.workspace.member-applications']];
$projects = ['My Projects', 'folder-kanban', 'member.workspace.projects', ['member.workspace.projects', 'member.projects.show', 'member.workspace.trainings', 'member.workspace.program-activities', 'member.training-attendance', 'member.activities', 'member.project-activity']];
$schedule = ['Schedule', 'calendar', 'member.workspace.schedules', ['member.workspace.schedules', 'member.meetings', 'member.meeting-record']];
$timeline = ['Timeline', 'layers', 'member.workspace.timeline'];
$projectMap = ['Project Map', 'map-pinned', 'member.project-map.index', ['member.project-map.*', 'member.workspace.gis']];
$projectStatus = ['Project Status', 'clipboard-check', 'member.project-status.index', 'member.project-status.*'];
$reports = ['Reports and Analytics', 'chart', 'member.workspace.reports'];

$associationGroups = [
    'Projects & Activities' => [$projects, $schedule, $timeline],
    'Monitoring' => [$projectMap, $projectStatus],
    'Insights' => [$reports],
];
$officerProjects = $projects;
$officerProjects[3][] = 'projects.issues.index';
$officerGroups = $associationGroups;
$officerGroups['Projects & Activities'][0] = $officerProjects;
$presidentGroups = $officerGroups;
$presidentGroups['Projects & Activities'][1][2] = 'member.meetings';

return [
    'member' => [
        'Association Members' => [
            $myAssociation,
            ['Project Issues', 'bell', 'member.workspace.issues', ['member.workspace.issues', 'projects.issues.index']],
        ],
    ] + $associationGroups,
    'association-officers' => [
        'president' => ['Association President' => [$myAssociation, $applicants]] + $presidentGroups,
        'vice_president' => ['Association Vice President' => [$myAssociation, $applicants]] + $officerGroups,
        'secretary' => [
            'Association Secretary' => [
                $myAssociation,
                ['Association Applicants', 'users', 'membership-applications.attendance'],
                $officerProjects,
                $schedule,
                $timeline,
                $projectMap,
                $projectStatus,
                $reports,
            ],
        ],
        'treasurer' => [
            'Association Treasurer' => [
                $myAssociation,
                ['Project Records', 'clipboard-check', 'member.workspace.monitoring', ['member.workspace.monitoring', 'projects.production']],
            ],
        ] + $officerGroups,
    ],
];
