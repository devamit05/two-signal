@php
    $index = $index ?? 0;
    $row = is_array($row ?? null) ? $row : [];
    $parameterGroups = $parameterGroups ?? [];
    $showOperator = (bool) ($showOperator ?? false);
    $disabled = (bool) ($disabled ?? false);
    $param = (string) ($row['parameter'] ?? '');
    $relation = (string) ($row['relation'] ?? '=');
    $value = (string) ($row['value'] ?? '');
    $operator = (string) ($row['operator'] ?? 'AND');
    $tagKey = (string) ($row['tag_key'] ?? '');
@endphp
<div class="segment-filter-row" data-index="{{ $index }}">
    <div class="filter-grid">
        <div class="field filter-operator-wrap" style="margin-bottom:0;{{ $showOperator ? '' : 'display:none' }}">
            <label>Join</label>
            <select name="filters[{{ $index }}][operator]" @disabled($disabled)>
                <option value="AND" @selected($operator === 'AND')>AND</option>
                <option value="OR" @selected($operator === 'OR')>OR</option>
            </select>
        </div>
        <div class="field" style="margin-bottom:0">
            <label>Parameter</label>
            <select name="filters[{{ $index }}][parameter]" class="filter-parameter" @disabled($disabled)>
                <option value="">— choose —</option>
                @foreach($parameterGroups as $group => $options)
                    <optgroup label="{{ $group }}">
                        @foreach($options as $option)
                            <option value="{{ $option['id'] }}" @selected($param === $option['id'])>
                                {{ $option['label'] }}
                            </option>
                        @endforeach
                    </optgroup>
                @endforeach
            </select>
        </div>
        <div class="field" style="margin-bottom:0">
            <label>Relation</label>
            <select name="filters[{{ $index }}][relation]" class="filter-relation" @disabled($disabled)>
                <option value="=" @selected($relation === '=')>=</option>
                <option value="!=" @selected($relation === '!=')>!=</option>
                <option value=">" @selected($relation === '>')>></option>
                <option value="<" @selected($relation === '<')><</option>
                <option value="exists" @selected($relation === 'exists')>exists</option>
                <option value="not_exists" @selected($relation === 'not_exists')>not_exists</option>
                <option value="in_array" @selected($relation === 'in_array')>in_array</option>
                <option value="not_in_array" @selected($relation === 'not_in_array')>not_in_array</option>
            </select>
        </div>
        <div class="field filter-value-wrap" style="margin-bottom:0">
            <label>Value</label>
            <input
                type="text"
                name="filters[{{ $index }}][value]"
                class="filter-value"
                value="{{ $value }}"
                list="filter-samples-{{ $index }}"
                placeholder="Value…"
                autocomplete="off"
                @disabled($disabled)
            >
            <datalist id="filter-samples-{{ $index }}"></datalist>
        </div>
        <div class="field" style="margin-bottom:0">
            <label>&nbsp;</label>
            <button type="button" class="btn danger remove-filter" title="Remove filter">Remove</button>
        </div>
        <div class="field tag-key-field" style="margin-bottom:0;display:none">
            <label>Tag key</label>
            <input
                type="text"
                name="filters[{{ $index }}][tag_key]"
                value="{{ $tagKey }}"
                placeholder="e.g. region"
                autocomplete="off"
                @disabled($disabled)
            >
        </div>
    </div>
    <p class="hint filter-param-hint" style="margin:0.45rem 0 0"></p>
</div>
