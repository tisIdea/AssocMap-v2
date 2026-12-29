<fieldset class="production-form-section" data-dimensions @if (!$historical) data-editor-dimensions hidden disabled @endif>
    <legend>Unit Dimensions</legend>
    <p data-current-dimensions></p>
    <label>Measurement method
        <select name="dimension_kind" @required($historical)>
            <option value="">{{ $historical ? 'Choose a method' : 'Leave measurements unchanged' }}</option>
            @foreach (['rectangle'=>'Rectangular cage','circle'=>'Circular cage','pond'=>'Pond length and width','measured_pond'=>'Measured pond area','lines'=>'Equal cultivation lines','measured_lines'=>'Measured total for unequal lines'] as $kind=>$name)
                @if (!$historical || in_array($kind, $records['dimensionMethods'], true))
                    <option value="{{ $kind }}">{{ $name }}</option>
                @endif
            @endforeach
        </select>
    </label>
    <div class="inventory-form-grid">
        @foreach ([
            'length_m'=>['Length (m)','rectangle pond'],
            'width_m'=>['Width (m)','rectangle pond'],
            'diameter_m'=>['Diameter (m)','circle'],
            'depth_m'=>['Effective water depth (m)','rectangle circle pond measured_pond'],
            'area_m2'=>['Measured surface area (m²)','measured_pond'],
            'line_count'=>['Number of cultivation lines','lines'],
            'line_length_m'=>['Usable length per line (m)','lines'],
            'total_length_m'=>['Total usable length (m)','measured_lines'],
        ] as $field=>[$caption,$methods])
            <label data-methods="{{ $methods }}" hidden>{{ $caption }}
                @if ($field === 'depth_m')<span data-optional hidden> (optional)</span>@endif
                <input name="{{ $field }}" type="number" min="{{ $field === 'line_count' ? '1' : '0.001' }}"
                    step="{{ $field === 'line_count' ? '1' : '0.001' }}" max="{{ $field === 'line_count' ? '2147483647' : '999999999.999' }}" disabled>
            </label>
        @endforeach
    </div>
    <label data-verification hidden>Reason for verification or update
        <textarea name="dimension_reason" rows="2" maxlength="2000" disabled></textarea>
    </label>
    <label class="inventory-confirm" data-verification hidden>
        <input type="checkbox" name="dimension_confirmed" value="1" disabled>
        @if ($historical)
            I confirm these measurements reflect the actual {{ $seaweed ? 'planting' : 'stocking' }} date of {{ $cycle->started_on->toDateString() }}. They cannot be replaced.
        @else
            I verified these physical measurements.
        @endif
    </label>
    @if ($historical)<input type="hidden" name="confirmed_on" value="{{ $cycle->started_on->toDateString() }}">@endif
</fieldset>
