<div class="admin-form-grid my-3" data-project-input-row>
    @foreach (['item' => 'Input name', 'quantity' => 'Quantity', 'unit' => 'Unit'] as $key => $label)
        @php($id = 'planned-input-'.$index.'-'.$key)
        @php($error = 'planned_inputs.'.$index.'.'.$key)
        <div class="admin-field">
            <label for="{{ $id }}">{{ $label }}</label>
            <input id="{{ $id }}" name="planned_inputs[{{ $index }}][{{ $key }}]" data-input-field="{{ $key }}"
                value="{{ is_scalar($input[$key] ?? null) ? $input[$key] : '' }}"
                @if ($key === 'quantity') type="number" min="0.01" max="999999999999.99" step="0.01"
                @else type="text" maxlength="{{ $key === 'item' ? 150 : 50 }}" @endif
                @error($error) aria-invalid="true" aria-describedby="{{ $id }}-error" @enderror>
            @error($error) <p class="error" id="{{ $id }}-error">{{ $message }}</p> @enderror
        </div>
    @endforeach
    <div class="admin-field">
        <label for="planned-input-{{ $index }}-stock_type">Stocking material</label>
        <select id="planned-input-{{ $index }}-stock_type" name="planned_inputs[{{ $index }}][stock_type]" data-input-field="stock_type">
            <option value="">Other input</option>
            <option value="fingerlings" @selected(($input['stock_type'] ?? null) === 'fingerlings')>Fingerlings</option>
            <option value="seaweed_propagules" @selected(($input['stock_type'] ?? null) === 'seaweed_propagules')>Seaweed propagules</option>
        </select>
        @error('planned_inputs.'.$index.'.stock_type') <p class="error">{{ $message }}</p> @enderror
    </div>
    <button type="button" class="workspace-button" data-project-remove-input hidden>Remove input</button>
</div>
