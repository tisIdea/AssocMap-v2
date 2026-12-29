@inject('associationAccess', 'App\Services\AssociationAccountAccess')

@php
    $workspaceMembership = $resolvedMembership ?? $associationAccess->memberships(auth('web')->user())
        ->with(['associationRole', 'officerTerms'])->first();
    $workspacePositions = $workspaceMembership ? $associationAccess->positions($workspaceMembership) : [];
    $officerMenus = config('workspaces.association-officers');
    $officerMenu = array_intersect_key($officerMenus, array_flip($workspacePositions));
    $officerNavigation = reset($officerMenu);
    $roleLabel = $officerNavigation ? array_key_first($officerNavigation) : 'Association Member';
    $memberNavigation = $workspaceMembership
        ? ($officerNavigation ?: config('workspaces.member'))
        : ['Association Member' => [['My Association', 'building', 'member.index', ['member.index', 'member.legacy']]]];
@endphp

@extends('layouts.workspace', [
    'workspaceNavigation' => $memberNavigation,
    'workspaceNavigationParameters' => $workspaceMembership ? array_fill_keys(
        ['member.associations.show', 'membership-applications.index', 'membership-applications.attendance', 'member.meetings'],
        ['association' => $workspaceMembership->association_id],
    ) : [],
    'collapsibleNavigation' => false,
])
@section('workspace-label', 'Association workspace')
@section('workspace-brand-label', 'Association')
@section('workspace-role', $roleLabel)
@section('workspace-home', route('member.index'))
@push('styles')
    @vite('resources/css/admin/records.css')
@endpush
