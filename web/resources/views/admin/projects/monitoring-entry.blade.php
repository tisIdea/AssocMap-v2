@if ($section === 'harvests')
    <p class="admin-record-note"><a href="{{ route('projects.production', $project) }}">Open production cycles to record a harvest</a>.</p>
@elseif ($section === 'sales' && $saleFor)
    <form class="admin-stacked-form admin-confirmation" method="POST" action="{{ route('admin.projects.harvests.sales.store', [$project, $saleFor]) }}">
        @csrf
        <h3>Record a sale</h3>
        <p class="admin-record-note">Harvested {{ $saleFor->quantity }} {{ $saleFor->unit }} on {{ $saleFor->harvest_date->format('M j, Y') }}.</p>
        <div class="admin-form-grid">
            <x-admin.project-field name="sale_date" label="Sale date" type="date" required />
            <x-admin.project-field name="quantity_sold" label="Quantity sold" type="number" min=".01" step=".01" required />
            <x-admin.project-field name="unit_price" label="Price per unit (PHP)" type="number" min="0" step=".01" required />
        </div>
        <div class="admin-record-actions">
            <button class="workspace-button" type="submit">Save sale</button>
            <a href="{{ route('admin.projects.show', ['project' => $project, 'records' => 'harvests']) }}#monitoring-records">Back to harvests</a>
        </div>
    </form>
@elseif ($section === 'sales')
    <p class="admin-record-note"><a href="{{ route('admin.projects.show', ['project' => $project, 'records' => 'harvests']) }}#monitoring-records">Open a harvest</a> to record its sale.</p>
@endif
