@extends('layouts.app')

@section('title', 'Segments')

@section('content')
    <h1>Segments</h1>
    @if(!empty($segmentsWarming))
        <div class="flash ok" id="segments-warming">Counting audiences in the background. You can keep using this page. An alert will show when the counts are ready.</div>
    @endif
    <p class="lede">
        Pre-created audiences from your OneSignal app (UK, USA, ROW, iOS, Android, and the rest),
        plus Twosignal’s local filters for compose.
    </p>

    @if($errors->any())
        <div class="flash err">
            <ul style="margin:0;padding-left:1.1rem">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="panel" style="margin-bottom:1.25rem">
        <h2 style="margin-top:0">Create segment</h2>
        <p class="hint" style="margin-top:0">
            Saved in the local database. This does not create an OneSignal segment and does not count toward the 20-segment limit.
        </p>

        <form method="post" action="{{ route('segments.store') }}" id="create-segment-form">
            @csrf
            <div class="grid-2">
                <div class="field">
                    <label for="segment_name">Name</label>
                    <input id="segment_name" type="text" name="name" value="{{ old('name') }}" maxlength="128" required placeholder="e.g. UK Subscribers">
                </div>
                <div class="field">
                    <label for="segment_description">Description (optional)</label>
                    <input id="segment_description" type="text" name="description" value="{{ old('description') }}" maxlength="255" placeholder="What this audience is for">
                </div>
            </div>

            <div style="font-size:0.72rem;font-weight:700;letter-spacing:0.07em;text-transform:uppercase;color:var(--muted);margin:0.85rem 0 0.45rem">
                Filters
            </div>
            <div id="segment-filter-rows">
                @php
                    $oldFilters = old('filters', [['parameter' => '', 'relation' => '=', 'value' => '', 'operator' => 'AND', 'tag_key' => '']]);
                    if (! is_array($oldFilters) || $oldFilters === []) {
                        $oldFilters = [['parameter' => '', 'relation' => '=', 'value' => '', 'operator' => 'AND', 'tag_key' => '']];
                    }
                @endphp
                @foreach($oldFilters as $i => $row)
                    @include('segments.partials.filter-row', [
                        'index' => $i,
                        'row' => $row,
                        'parameterGroups' => $parameterGroups,
                        'showOperator' => $i > 0,
                        'disabled' => false,
                    ])
                @endforeach
            </div>

            <div style="display:flex;flex-wrap:wrap;gap:0.5rem;margin-top:0.65rem;align-items:center">
                <button type="button" class="btn" id="add-segment-filter">Add filter</button>
                <button class="btn primary" type="submit">Create segment</button>
                <span class="hint" id="segment-filter-hint" style="margin:0"></span>
            </div>
        </form>
    </div>

    <div class="panel" style="margin-bottom:1.25rem">
        <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:0.75rem">
            <div>
                <h2 style="margin:0">OneSignal segments</h2>
                <p class="hint" style="margin:0.35rem 0 0">
                    Same segments you manage in OneSignal. Sends that use these go out via
                    <code>included_segments</code> (OneSignal resolves membership).
                </p>
            </div>
            <form method="post" action="{{ route('segments.refresh') }}">
                @csrf
                <button class="btn" type="submit" @disabled(! $oneSignalConfigured)>Refresh from OneSignal</button>
            </form>
        </div>

        @if(! $oneSignalConfigured)
            <p class="flash err" style="margin:1rem 0 0">
                OneSignal is not configured. Set <code>ONESIGNAL_APP_ID</code> and <code>ONESIGNAL_REST_API_KEY</code> in <code>.env</code>.
            </p>
        @elseif($oneSignalError)
            <p class="flash err" style="margin:1rem 0 0">{{ $oneSignalError }}</p>
        @elseif($oneSignalSegments->isEmpty())
            <p class="muted" style="margin:1rem 0 0">No segments returned from OneSignal yet.</p>
        @else
            @foreach($oneSignalSegments as $group => $items)
                <div style="margin-top:1.25rem">
                    <div style="font-size:0.72rem;font-weight:700;letter-spacing:0.07em;text-transform:uppercase;color:var(--muted);margin-bottom:0.55rem">
                        {{ $group }}
                        <span class="muted" style="font-weight:500;letter-spacing:0;text-transform:none;margin-left:0.35rem">
                            · {{ $items->count() }}
                        </span>
                    </div>
                    <div class="onesignal-segment-grid">
                        @foreach($items as $segment)
                            <div class="onesignal-segment-card {{ $segment['is_active'] ? '' : 'is-inactive' }}">
                                <div class="onesignal-segment-card-top">
                                    <strong>{{ $segment['name'] }}</strong>
                                    <div class="onesignal-segment-pills">
                                        @if($segment['is_active'])
                                            <span class="pill sent">Active</span>
                                        @else
                                            <span class="pill draft">Inactive</span>
                                        @endif
                                        @if($segment['read_only'])
                                            <span class="pill">Read-only</span>
                                        @endif
                                    </div>
                                </div>
                                <p class="hint" style="margin:0.45rem 0 0.65rem">{{ $segment['description'] }}</p>
                                <div class="muted" style="font-size:0.75rem;margin-bottom:0.75rem">
                                    @if($segment['updated_at'])
                                        Updated {{ \Illuminate\Support\Carbon::parse($segment['updated_at'])->diffForHumans() }}
                                    @elseif($segment['created_at'])
                                        Created {{ \Illuminate\Support\Carbon::parse($segment['created_at'])->diffForHumans() }}
                                    @endif
                                    <div style="margin-top:0.2rem"><code style="font-size:0.7rem">{{ $segment['id'] }}</code></div>
                                </div>
                                <div style="display:flex;gap:0.4rem;flex-wrap:wrap">
                                    <a class="btn push" href="{{ route('push.create', ['segment' => $segment['key']]) }}">Push</a>
                                    <a class="btn email" href="{{ route('email.create', ['segment' => $segment['name']]) }}">Email</a>
                                    @if(! $segment['read_only'])
                                        <form
                                            method="post"
                                            action="{{ route('segments.destroy', $segment['id']) }}"
                                            style="display:inline"
                                            onsubmit="return confirm('Delete OneSignal segment {{ $segment['name'] }}? This cannot be undone.')"
                                        >
                                            @csrf
                                            @method('DELETE')
                                            <button class="btn danger" type="submit">Delete</button>
                                        </form>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endforeach
        @endif
    </div>

    @php $localAudiences = $localAudiences ?? collect(); @endphp
    <div class="panel" style="margin-bottom:1.25rem">
        <h2>Saved Twosignal audiences</h2>
        <p class="hint" style="margin-top:0">
            Built from the local <code>app_users</code> database (subscription, platform, tags, first seen, last seen).
            A name list is matched from OneSignal when you open it, then stored here until the next load.
            These can be emailed with Resend and pushed with local user IDs, and they do not count toward OneSignal’s 20-segment cap.
            OneSignal device segments above cannot.
        </p>
        @if($localAudiences->isEmpty())
            <p class="muted" style="margin:0.75rem 0 0">None yet. Ask the AI composer to create one, e.g. “create a segment of UK subscribers for email”.</p>
        @else
            <table style="margin-top:0.75rem">
                <thead>
                <tr>
                    <th>Audience</th>
                    <th>Rules</th>
                    <th>Matching users</th>
                    <th></th>
                </tr>
                </thead>
                <tbody>
                @foreach($localAudiences as $audience)
                    <tr>
                        <td>
                            <strong>{{ $audience->name }}</strong>
                            @if($audience->description)
                                <div class="muted" style="font-size:0.82rem;margin-top:0.2rem">{{ $audience->description }}</div>
                            @endif
                        </td>
                        <td class="muted" style="font-size:0.85rem">{{ $audience->audienceLabel() }}</td>
                        <td>{{ $audience->matchCount() === null ? 'Not refreshed' : number_format($audience->matchCount()) }}</td>
                        <td style="white-space:nowrap">
                            @if($audience->refreshesFromOneSignal())
                                <form method="post" action="{{ route('segments.local.refresh', $audience) }}" style="display:inline">
                                    @csrf
                                    <button class="btn" type="submit">Refresh</button>
                                </form>
                            @endif
                            <a class="btn" href="{{ route('segments.members', ['audience' => $audience->id]) }}">Members</a>
                            <a class="btn push" href="{{ route('push.create', ['audience' => $audience->id]) }}">Push</a>
                            <a class="btn email" href="{{ route('email.create', ['audience' => $audience->id]) }}">Email</a>
                            <form method="post" action="{{ route('segments.local.destroy', $audience) }}" style="display:inline" onsubmit="return confirm('Delete audience {{ $audience->name }}?')">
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

    <div class="panel">
        <h2>Twosignal local filters</h2>
        <p class="hint" style="margin-top:0">
            Built from your local <code>app_users</code> table for compose when you are not using a OneSignal segment.
            Within a group = any of; across groups / tags = all must match.
        </p>

        @foreach($localSegments as $group => $items)
            <div style="margin-top:1rem">
                <div style="font-size:0.72rem;font-weight:700;letter-spacing:0.07em;text-transform:uppercase;color:var(--muted);margin-bottom:0.45rem">
                    {{ $group }}
                </div>
                <table>
                    <thead>
                    <tr>
                        <th>Filter</th>
                        <th>Users</th>
                        <th>With OneSignal ID</th>
                        <th></th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach($items as $segment)
                        <tr>
                            <td>
                                <strong>{{ $segment['label'] }}</strong>
                                <div class="muted" style="font-size:0.82rem;margin-top:0.2rem">{{ $segment['description'] }}</div>
                                <code style="font-size:0.75rem">{{ $segment['key'] }}</code>
                            </td>
                            <td>{{ $segment['users'] === null ? '…' : number_format($segment['users']) }}</td>
                            <td>{{ $segment['with_onesignal'] === null ? '…' : number_format($segment['with_onesignal']) }}</td>
                            <td style="white-space:nowrap">
                                <a class="btn" href="{{ route('segments.members', ['segment_keys' => [$segment['key']]]) }}">Members</a>
                                <a class="btn push" href="{{ route('push.create', ['segment' => $segment['key']]) }}">Push</a>
                                <a class="btn email" href="{{ route('email.create', ['segment' => $segment['key']]) }}">Email</a>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endforeach
    </div>

    <div class="panel">
        <h2>OneSignal tag keys</h2>
        <p class="hint" style="margin-top:0">
            These appear in the audience builder as a dropdown. You type the value when composing.
        </p>
        @if(count($tagKeys))
            <table>
                <thead>
                <tr>
                    <th>Tag</th>
                    <th>Example values seen</th>
                </tr>
                </thead>
                <tbody>
                @foreach($tagKeys as $tagKey)
                    <tr>
                        <td><code>{{ $tagKey }}</code></td>
                        <td class="muted">{{ implode(', ', $tagSamples[$tagKey] ?? []) ?: '—' }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @else
            <p class="muted" style="margin:0">No tags found on <code>app_users.tags</code> yet.</p>
        @endif
    </div>

    <template id="segment-filter-row-template">
        @include('segments.partials.filter-row', [
            'index' => '__INDEX__',
            'row' => ['parameter' => '', 'relation' => '=', 'value' => '', 'operator' => 'AND', 'tag_key' => ''],
            'parameterGroups' => $parameterGroups,
            'showOperator' => true,
            'disabled' => ! $oneSignalConfigured,
        ])
    </template>
@endsection

@push('styles')
<style>
    .onesignal-segment-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(16.5rem, 1fr));
        gap: 0.75rem;
    }
    .onesignal-segment-card {
        border: 1px solid var(--line);
        border-radius: 12px;
        background: #fff;
        padding: 0.9rem 1rem;
        box-shadow: 0 1px 0 rgba(15, 30, 24, 0.03);
    }
    .onesignal-segment-card.is-inactive { opacity: 0.72; }
    .onesignal-segment-card-top {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: 0.5rem;
    }
    .onesignal-segment-card-top strong {
        font-size: 1.05rem;
        line-height: 1.25;
    }
    .onesignal-segment-pills {
        display: flex;
        flex-wrap: wrap;
        gap: 0.25rem;
        justify-content: flex-end;
    }
    .segment-filter-row {
        border: 1px solid var(--line);
        border-radius: 10px;
        padding: 0.75rem 0.85rem;
        margin-bottom: 0.55rem;
        background: var(--bg-2, #f7f8f7);
    }
    .segment-filter-row .filter-grid {
        display: grid;
        grid-template-columns: 7rem 1fr 7rem minmax(8rem, 1fr) auto;
        gap: 0.55rem;
        align-items: end;
    }
    @media (max-width: 860px) {
        .segment-filter-row .filter-grid {
            grid-template-columns: 1fr 1fr;
        }
    }
    .segment-filter-row .tag-key-field { grid-column: 1 / -1; }
</style>
@endpush

@push('scripts')
<script>
(() => {
    const meta = @json($parameterMeta);
    const rowsEl = document.getElementById('segment-filter-rows');
    const addBtn = document.getElementById('add-segment-filter');
    const template = document.getElementById('segment-filter-row-template');
    const hintEl = document.getElementById('segment-filter-hint');
    if (!rowsEl || !template) return;

    let nextIndex = rowsEl.querySelectorAll('.segment-filter-row').length;

    function applyRow(row) {
        const paramSelect = row.querySelector('.filter-parameter');
        const relationSelect = row.querySelector('.filter-relation');
        const valueInput = row.querySelector('.filter-value');
        const valueWrap = row.querySelector('.filter-value-wrap');
        const tagKeyWrap = row.querySelector('.tag-key-field');
        const datalist = row.querySelector('datalist');
        const hint = row.querySelector('.filter-param-hint');
        if (!paramSelect || !relationSelect) return;

        const id = paramSelect.value;
        const info = meta[id] || null;

        const previousRelation = relationSelect.value;
        relationSelect.innerHTML = '';
        const relations = (info && info.relations) ? info.relations : ['='];
        relations.forEach((rel) => {
            const opt = document.createElement('option');
            opt.value = rel;
            opt.textContent = rel;
            if (rel === previousRelation) opt.selected = true;
            relationSelect.appendChild(opt);
        });
        if (![...relationSelect.options].some((o) => o.selected) && relationSelect.options.length) {
            relationSelect.options[0].selected = true;
        }

        const relation = relationSelect.value;
        const needsValue = !['exists', 'not_exists'].includes(relation);
        if (valueWrap) valueWrap.style.display = needsValue ? '' : 'none';
        if (valueInput) {
            valueInput.disabled = !needsValue;
            if (info && info.value_mode === 'hours') {
                valueInput.placeholder = 'Hours ago…';
            } else if (info && info.value_mode === 'number') {
                valueInput.placeholder = 'Number…';
            } else {
                valueInput.placeholder = 'Value…';
            }
        }

        if (tagKeyWrap) {
            tagKeyWrap.style.display = (info && info.needs_tag_key) ? '' : 'none';
            const tagInput = tagKeyWrap.querySelector('input');
            if (tagInput) tagInput.disabled = !(info && info.needs_tag_key);
        }

        if (datalist) {
            datalist.innerHTML = '';
            (info?.sample_values || []).forEach((v) => {
                const opt = document.createElement('option');
                opt.value = v;
                datalist.appendChild(opt);
            });
        }

        if (hint) hint.textContent = info?.hint || '';
        if (hintEl && info?.hint) hintEl.textContent = info.hint;
    }

    function reindex() {
        rowsEl.querySelectorAll('.segment-filter-row').forEach((row, i) => {
            row.dataset.index = String(i);
            row.querySelectorAll('[name]').forEach((el) => {
                el.name = el.name.replace(/filters\[\d+\]|filters\[__INDEX__\]/, `filters[${i}]`);
            });
            const opWrap = row.querySelector('.filter-operator-wrap');
            if (opWrap) opWrap.style.display = i === 0 ? 'none' : '';
            const removeBtn = row.querySelector('.remove-filter');
            if (removeBtn) removeBtn.style.visibility = rowsEl.querySelectorAll('.segment-filter-row').length > 1 ? 'visible' : 'hidden';
            applyRow(row);
        });
    }

    rowsEl.addEventListener('change', (e) => {
        const row = e.target.closest('.segment-filter-row');
        if (row && (e.target.classList.contains('filter-parameter') || e.target.classList.contains('filter-relation'))) {
            applyRow(row);
        }
    });

    rowsEl.addEventListener('click', (e) => {
        const btn = e.target.closest('.remove-filter');
        if (!btn) return;
        const row = btn.closest('.segment-filter-row');
        if (!row) return;
        if (rowsEl.querySelectorAll('.segment-filter-row').length <= 1) return;
        row.remove();
        reindex();
    });

    addBtn?.addEventListener('click', () => {
        const html = template.innerHTML.replaceAll('__INDEX__', String(nextIndex++));
        const wrap = document.createElement('div');
        wrap.innerHTML = html.trim();
        const row = wrap.firstElementChild;
        if (!row) return;
        rowsEl.appendChild(row);
        reindex();
    });

    reindex();
})();
</script>
@if(!empty($segmentsWarming))
<script>
    (function () {
        const url = @json(route('segments.background'));
        const timer = setInterval(async () => {
            try {
                const response = await fetch(url, { headers: { 'Accept': 'application/json' } });
                const data = await response.json();
                if (data.status === 'running') return;
                clearInterval(timer);
                alert(data.status === 'failed'
                    ? (data.message || 'Counting segments failed.')
                    : 'Segment counts are ready.');
                window.location.reload();
            } catch (error) {
                clearInterval(timer);
            }
        }, 4000);
    })();
</script>
@endif
@endpush
