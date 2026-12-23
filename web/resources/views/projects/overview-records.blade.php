@switch($tab)
    @case('sites')
        <div class="grid gap-4 xl:grid-cols-2">
            @include('projects.overview-list', ['heading' => 'Sites', 'items' => $records['sites'], 'type' => 'sites', 'empty' => 'No sites have been recorded.'])
            @include('projects.overview-list', ['heading' => 'Production units', 'items' => $records['units'], 'type' => 'units', 'empty' => 'No units have been registered.'])
        </div>
        @break
    @default
        @include('projects.overview-list', ['heading' => $tabs[$tab], 'items' => $records, 'type' => $tab, 'empty' => 'No records on this page.'])
@endswitch
