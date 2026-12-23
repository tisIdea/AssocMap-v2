@props(['status'])
@php
    $appearance = match ($status) {
        \App\Models\ProjectStatus::NotStarted => 'project-status-not-started',
        \App\Models\ProjectStatus::Ongoing => 'project-status-ongoing',
        \App\Models\ProjectStatus::Suspended => 'project-status-suspended',
        \App\Models\ProjectStatus::Completed => 'project-status-completed',
    };
@endphp
<x-admin.status {{ $attributes->class($appearance) }}>{{ $status->value }}</x-admin.status>
