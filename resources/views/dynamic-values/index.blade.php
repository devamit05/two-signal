@extends('layouts.app')

@section('title', 'Dynamic values')

@section('content')
    <h1>Dynamic values</h1>
    <p class="lede">
        Map friendly shortcuts used in compose (e.g. <code>{{ '{' . '{' }} name {{ '}' . '}' }}</code>) to OneSignal sources
        (e.g. <code>tag.name</code>). You can also type sources as <code>tag=name</code>.
    </p>

    @if (! empty($tableMissing ?? false))
        <div class="flash err">
            Table <code>dynamic_values</code> is missing. On the server run:
            <code>php artisan migrate --force</code>
        </div>
    @endif

    <div class="panel">
        <h2>Add mapping</h2>
        <form method="post" action="{{ route('dynamic-values.store') }}" class="grid-2">
            @csrf
            <div class="field">
                <label for="label">Label (button text)</label>
                <input id="label" type="text" name="label" value="{{ old('label') }}" placeholder="Name" required>
            </div>
            <div class="field">
                <label for="key">Shortcut key</label>
                <input id="key" type="text" name="key" value="{{ old('key') }}" placeholder="name" required pattern="[A-Za-z][A-Za-z0-9_]*">
                <p class="hint">Inserted as <code>{{ '{' . '{' }} name {{ '}' . '}' }}</code></p>
            </div>
            <div class="field">
                <label for="source">Source</label>
                <input id="source" type="text" name="source" list="source-suggestions" value="{{ old('source') }}" placeholder="tag=name or tag.name" required>
                <datalist id="source-suggestions">
                    @foreach($suggestions as $suggestion)
                        <option value="{{ $suggestion['value'] }}">{{ $suggestion['group'] }} · {{ $suggestion['label'] }}</option>
                    @endforeach
                </datalist>
                <p class="hint">Examples: <code>tag=name</code>, <code>tag.bs_email</code>, <code>data_feed.rewards.points</code></p>
            </div>
            <div class="field">
                <label for="sort_order">Sort order</label>
                <input id="sort_order" type="number" name="sort_order" value="{{ old('sort_order', 100) }}" min="0">
            </div>
            <div class="field" style="grid-column:1 / -1">
                <label><input type="checkbox" name="is_active" value="1" checked> Active (show on compose)</label>
            </div>
            <div style="grid-column:1 / -1">
                <button class="btn primary" type="submit">Add dynamic value</button>
            </div>
        </form>
    </div>

    <div class="panel">
        <h2>Configured values</h2>
        @if($values->isEmpty())
            <p class="muted" style="margin:0">No mappings yet.</p>
        @else
            <table>
                <thead>
                <tr>
                    <th>Label</th>
                    <th>Shortcut</th>
                    <th>Source</th>
                    <th>Order</th>
                    <th>Active</th>
                    <th></th>
                </tr>
                </thead>
                <tbody>
                @foreach($values as $value)
                    <tr>
                        <td colspan="6" style="padding:0;border:0">
                            <form method="post" action="{{ route('dynamic-values.update', $value) }}" class="dyn-row">
                                @csrf
                                @method('PUT')
                                <div class="dyn-grid">
                                    <input type="text" name="label" value="{{ old('label_'.$value->id, $value->label) }}" required>
                                    <div>
                                        <code>{{ '{' . '{' }}</code>
                                        <input type="text" name="key" value="{{ old('key_'.$value->id, $value->key) }}" required pattern="[A-Za-z][A-Za-z0-9_]*" style="width:7rem;display:inline-block">
                                        <code>{{ '}' . '}' }}</code>
                                    </div>
                                    <input type="text" name="source" list="source-suggestions" value="{{ old('source_'.$value->id, $value->source) }}" required>
                                    <input type="number" name="sort_order" value="{{ $value->sort_order }}" min="0" style="width:5rem">
                                    <label style="margin:0;display:flex;align-items:center;gap:0.35rem;font-weight:500">
                                        <input type="checkbox" name="is_active" value="1" @checked($value->is_active)> On
                                    </label>
                                    <div style="display:flex;gap:0.4rem;flex-wrap:wrap">
                                        <button class="btn" type="submit">Save</button>
                                    </div>
                                </div>
                            </form>
                            <form method="post" action="{{ route('dynamic-values.destroy', $value) }}" style="padding:0 0.45rem 0.7rem" onsubmit="return confirm('Remove {{ $value->label }}?')">
                                @csrf
                                @method('DELETE')
                                <button class="btn danger" type="submit">Delete</button>
                            </form>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </div>
@endsection

@push('styles')
<style>
    .dyn-grid {
        display: grid;
        grid-template-columns: 1fr 1.1fr 1.4fr 5rem auto auto;
        gap: 0.55rem;
        align-items: center;
        padding: 0.7rem 0.45rem;
        border-bottom: 1px solid var(--line);
    }
    @media (max-width: 900px) {
        .dyn-grid { grid-template-columns: 1fr; }
    }
</style>
@endpush
