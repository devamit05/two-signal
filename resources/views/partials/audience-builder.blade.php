{{-- Expects: $segments, $tagKeys (seed only), $tagSamples, $preselect, $preselectTags, $matchCount, optional $individualUsers, $targetMode, $individualLookup --}}
@php
    $channel = $channel ?? 'push';
    $emailOnly = $channel === 'email';
    $selected = old('segment_keys', $preselect ?? ['all']);
    if (! is_array($selected)) {
        $selected = [$selected];
    }
    $selected = array_values(array_unique(array_filter($selected)));
    $tagRows = old('tag_filters', $preselectTags ?? [['key' => '', 'value' => '']]);
    if (! is_array($tagRows) || $tagRows === []) {
        $tagRows = [['key' => '', 'value' => '']];
    }
    if ($emailOnly) {
        $localised = \App\Support\LocalAudienceMapper::localise($selected, $tagRows);
        $selected = $localised['segment_keys'];
        $tagRows = $localised['tag_filters'] !== []
            ? $localised['tag_filters']
            : [['key' => '', 'value' => '']];
    }
    // Either All, or specific filters — not both. OneSignal segments also exclusive vs local filters.
    $hasOneSignalSelected = ! $emailOnly && collect($selected)->contains(fn ($key) => str_starts_with((string) $key, 'onesignal:'));
    if ($hasOneSignalSelected) {
        $selected = array_values(array_filter($selected, fn ($key) => str_starts_with((string) $key, 'onesignal:')));
    } elseif (in_array('all', $selected, true) && count($selected) > 1) {
        $selected = array_values(array_filter($selected, fn ($key) => $key !== 'all'));
    }
    if ($selected === []) {
        $selected = ['all'];
    }
    $targetMode = old('target_mode', $targetMode ?? 'segments');
    $individualLookup = old('individual_lookup', $individualLookup ?? '');
    $individualUserId = old('individual_user_id', $individualUserId ?? '');
    $individualUsers = $individualUsers ?? collect();
    $tagKeys = $tagKeys ?? [];
    if ($emailOnly) {
        $tagKeys = array_values(array_unique(array_merge(
            $tagKeys,
            collect($tagRows)->pluck('key')->filter()->all()
        )));
    }
@endphp

<div class="panel audience-builder" style="background:var(--bg-2);box-shadow:none;margin:0 0 1.25rem">
    <h2>Audience</h2>
    <p class="hint" style="margin-top:0">
        Choose who should get this message.
        @if($emailOnly)
            Resend emails always use Twosignal’s local <code>app_users</code> filters so we have email addresses.
        @else
            Targeting works like OneSignal filters.
        @endif
    </p>

    <div class="audience-howto">
        <strong>How selection works</strong>
        <ol>
            @if(! $emailOnly)
                <li><strong>OneSignal segments</strong> — use your pre-created OS audiences (UK, USA, ROW, iOS, Android, …). Multiple = any of. Cannot mix with local filters.</li>
            @endif
            <li><strong>All</strong> — send to everyone via local “All” (clears other local chips).</li>
            <li><strong>Within a local group</strong> — pick more than one for “any of” (e.g. iOS <em>or</em> Android).</li>
            <li>
                <strong>Across local groups / tags</strong> — all must match. Activity chips (joined / last seen) come from <code>app_users</code>.
            </li>
        </ol>
    </div>

    @if(!empty($localAudienceId))
        <input type="hidden" name="local_audience_id" id="local-audience-id" value="{{ $localAudienceId }}">
    @endif

    <div class="field" style="margin-bottom:1rem">
        <div class="segment-grid">
            <label class="segment-chip">
                <input type="radio" name="target_mode" value="segments" class="target-mode-input" @checked($targetMode === 'segments')>
                <span>Segments / tags</span>
            </label>
            <label class="segment-chip">
                <input type="radio" name="target_mode" value="individual" class="target-mode-input" @checked($targetMode === 'individual')>
                <span>Single ID or email</span>
            </label>
        </div>
    </div>

    <div id="audience-summary" class="flash ok" style="margin:0.75rem 0">
        Matching recipients: <strong id="audience-count">{{ $matchCount === null ? '…' : number_format($matchCount) }}</strong>
        <span class="muted" id="audience-label" style="display:block;margin-top:0.35rem;font-size:0.85rem"></span>
        <span id="audience-explain" style="display:block;margin-top:0.45rem;font-size:0.9rem;line-height:1.45"></span>
    </div>

    <div id="audience-segments-panel" @style(['display:none' => $targetMode === 'individual'])>
        @php $oneSignalSegments = $emailOnly ? collect() : ($oneSignalSegments ?? collect()); @endphp
        @if($oneSignalSegments->isNotEmpty())
            <div class="audience-group" style="margin-bottom:1.15rem" data-audience-group="OneSignal">
                <div style="font-size:0.72rem;font-weight:700;letter-spacing:0.07em;text-transform:uppercase;color:var(--muted);margin-bottom:0.25rem">
                    OneSignal segments
                </div>
                <p class="hint" style="margin:0 0 0.45rem">
                    Pre-created in OneSignal (UK, USA, ROW, iOS, Android, …). Pick one or more — they combine as “any of”.
                    Cannot be mixed with Twosignal filters or tag rows below.
                </p>
                @foreach($oneSignalSegments as $group => $items)
                    <div style="margin-bottom:0.65rem">
                        <div style="font-size:0.7rem;font-weight:650;color:var(--muted);margin-bottom:0.35rem">{{ $group }}</div>
                        <div class="segment-grid">
                            @foreach($items as $segment)
                                <label class="segment-chip">
                                    <input
                                        type="checkbox"
                                        name="segment_keys[]"
                                        value="{{ $segment['key'] }}"
                                        class="segment-input onesignal-segment-input"
                                        data-group="OneSignal · {{ $segment['group'] }}"
                                        data-label="{{ $segment['name'] }}"
                                        data-onesignal="1"
                                        @checked(in_array($segment['key'], $selected, true))
                                    >
                                    <span>{{ $segment['name'] }}</span>
                                </label>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>
            <hr style="border:0;border-top:1px solid var(--line);margin:0 0 1rem">
            <div style="font-size:0.72rem;font-weight:700;letter-spacing:0.07em;text-transform:uppercase;color:var(--muted);margin-bottom:0.45rem">
                Twosignal local filters
            </div>
        @endif

        @foreach($segments as $group => $items)
            @php
                $isReach = $group === 'Reach';
                $isPlatform = $group === 'Platform';
                $isSubscription = $group === 'Subscription';
                $isTheme = str_starts_with($group, 'Theme');
                $isActivity = $group === 'Activity';
                $groupHint = match (true) {
                    $isReach => 'Use All alone for everyone. Choosing any other chip turns All off.',
                    $isPlatform => 'Pick one or both — iOS and Android combine (any of).',
                    $isSubscription => 'Pick one, or both to include either status. Combined with other groups using AND.',
                    $isTheme => 'Pick one or more themes — matched as any of. Combined with other groups using AND.',
                    $isActivity => 'Matched against app_users.first_seen / last_seen. Uncheck to drop this window.',
                    default => 'Multiple chips in this group combine as “any of”.',
                };
            @endphp
            <div class="audience-group" style="margin-bottom:1rem" data-audience-group="{{ $group }}">
                <div style="font-size:0.72rem;font-weight:700;letter-spacing:0.07em;text-transform:uppercase;color:var(--muted);margin-bottom:0.25rem">
                    {{ $group }}
                </div>
                <p class="hint" style="margin:0 0 0.45rem">{{ $groupHint }}</p>
                <div class="segment-grid">
                    @foreach($items as $segment)
                        <label class="segment-chip">
                            <input
                                type="checkbox"
                                name="segment_keys[]"
                                value="{{ $segment['key'] }}"
                                class="segment-input"
                                data-group="{{ $group }}"
                                data-label="{{ $segment['label'] }}"
                                @checked(in_array($segment['key'], $selected, true))
                            >
                            <span>{{ $segment['label'] }}</span>
                        </label>
                    @endforeach
                </div>
            </div>
        @endforeach

        <div style="margin-bottom:0.35rem">
            <div style="font-size:0.72rem;font-weight:700;letter-spacing:0.07em;text-transform:uppercase;color:var(--muted);margin-bottom:0.25rem">
                OneSignal tags
            </div>
            <p class="hint" style="margin:0 0 0.45rem">
                Optional. Each filled tag row must also match (AND), on top of the segment chips above.
            </p>
            <p class="hint" id="tag-keys-status" style="display:none;margin-top:0"></p>
            <div id="tag-filter-rows">
                @foreach($tagRows as $i => $row)
                    <div class="tag-filter-row grid-2" style="margin-bottom:0.55rem;align-items:end">
                        <div class="field" style="margin-bottom:0">
                            <label>Tag</label>
                            <select name="tag_filters[{{ $i }}][key]" class="tag-key-input">
                                <option value="">— none —</option>
                                @foreach($tagKeys as $tagKey)
                                    <option value="{{ $tagKey }}" @selected(($row['key'] ?? '') === $tagKey)>{{ $tagKey }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="field" style="margin-bottom:0">
                            <label>Value</label>
                            <input
                                type="text"
                                name="tag_filters[{{ $i }}][value]"
                                class="tag-value-input"
                                value="{{ $row['value'] ?? '' }}"
                                list="tag-suggestions-{{ $i }}"
                                placeholder="Type value…"
                                autocomplete="off"
                            >
                            <datalist id="tag-suggestions-{{ $i }}"></datalist>
                        </div>
                    </div>
                @endforeach
            </div>
            <button type="button" class="btn" id="add-tag-row" style="margin-top:0.35rem">Add tag filter</button>
        </div>
    </div>

    <div id="audience-individual-panel" @style(['display:none' => $targetMode !== 'individual'])>
        <div class="field">
            <label for="individual_user_search">Search users</label>
            <input
                id="individual_user_search"
                type="search"
                placeholder="Name, email, or ID…"
                autocomplete="off"
            >
        </div>
        <div class="field">
            <label for="individual_user_id">Pick a user</label>
            <select id="individual_user_id" name="individual_user_id">
                <option value="">— or type below —</option>
                @foreach($individualUsers as $u)
                    <option value="{{ $u->id }}" @selected((string) $individualUserId === (string) $u->id)>
                        {{ $u->displayName() }}
                        @if(!empty($u->tags['bs_email'])) — {{ $u->tags['bs_email'] }} @endif
                        @if($u->user_id) ({{ $u->user_id }}) @endif
                    </option>
                @endforeach
            </select>
        </div>
        <div class="field" style="margin-bottom:0">
            <label for="individual_lookup">Or ID / email</label>
            <input
                id="individual_lookup"
                type="text"
                name="individual_lookup"
                value="{{ $individualLookup }}"
                placeholder="timdoel85@googlemail.com · bs_timdoel85 · onesignal id"
                autocomplete="off"
            >
            <p class="hint">Accepts email, user id, OneSignal id, or RevenueCat / external id.</p>
        </div>
    </div>
</div>

<style>
    .segment-grid { display: flex; flex-wrap: wrap; gap: 0.45rem; }
    .segment-chip {
        display: inline-flex; align-items: center; gap: 0.4rem;
        padding: 0.45rem 0.7rem; border: 1px solid var(--line); border-radius: 999px;
        background: #fff; font-size: 0.86rem; font-weight: 500; cursor: pointer; user-select: none;
    }
    .segment-chip:has(input:checked) {
        border-color: var(--accent); background: var(--accent-soft); color: var(--accent);
    }
    .segment-chip input { width: auto; margin: 0; }
    .audience-howto {
        margin: 0 0 1rem;
        padding: 0.75rem 0.9rem;
        border: 1px solid var(--line);
        border-radius: 10px;
        background: #fff;
        font-size: 0.86rem;
        color: var(--ink);
    }
    .audience-howto strong { display: block; margin-bottom: 0.35rem; }
    .audience-howto ol {
        margin: 0;
        padding-left: 1.15rem;
        color: var(--muted);
        line-height: 1.45;
    }
    .audience-howto li { margin: 0.2rem 0; }
    .audience-howto em { font-style: normal; font-weight: 650; color: var(--ink); }
</style>

<script>
(() => {
    const previewUrl = @json(route('audience.preview'));
    const tagKeysUrl = @json(route('tags.keys'));
    const tagSamplesUrl = @json(route('tags.samples'));
    const userSearchUrl = @json(route('users.search'));
    const csrf = @json(csrf_token());
    let tagSamples = @json($tagSamples ?? []);
    let tagKeys = @json($tagKeys ?? []);
    let tagKeysLoaded = false;
    let tagKeysPromise = null;
    const countEl = document.getElementById('audience-count');
    const labelEl = document.getElementById('audience-label');
    const explainEl = document.getElementById('audience-explain');
    const rowsEl = document.getElementById('tag-filter-rows');
    const addBtn = document.getElementById('add-tag-row');
    const tagStatusEl = document.getElementById('tag-keys-status');
    const segmentsPanel = document.getElementById('audience-segments-panel');
    const individualPanel = document.getElementById('audience-individual-panel');
    const lookupEl = document.getElementById('individual_lookup');
    const userSelectEl = document.getElementById('individual_user_id');
    const userSearchEl = document.getElementById('individual_user_search');

    const segmentInputs = () => [...document.querySelectorAll('.segment-input')];
    const modeInputs = () => [...document.querySelectorAll('.target-mode-input')];

    function currentMode() {
        return modeInputs().find(i => i.checked)?.value || 'segments';
    }

    function syncModeUi() {
        const individual = currentMode() === 'individual';
        if (segmentsPanel) segmentsPanel.style.display = individual ? 'none' : '';
        if (individualPanel) individualPanel.style.display = individual ? '' : 'none';
        if (!individual) return;
        ensureUserOptions();
    }

    function collectTags() {
        if (!rowsEl) return [];
        return [...rowsEl.querySelectorAll('.tag-filter-row')].map(row => ({
            key: row.querySelector('.tag-key-input')?.value || '',
            value: (row.querySelector('.tag-value-input')?.value || '').trim(),
        })).filter(t => t.key && t.value);
    }

    function fillTagKeySelect(select, selected) {
        if (!select) return;
        const current = selected ?? select.value;
        select.innerHTML = '<option value="">— none —</option>' +
            tagKeys.map(k => `<option value="${k}">${k}</option>`).join('');
        if (current) select.value = current;
    }

    function applyTagKeysToRows() {
        rowsEl?.querySelectorAll('.tag-key-input').forEach(sel => fillTagKeySelect(sel, sel.value));
    }

    async function ensureTagKeys() {
        if (tagKeysLoaded) {
            return tagKeys;
        }
        if (tagKeysPromise) {
            return tagKeysPromise;
        }
        if (tagStatusEl) {
            tagStatusEl.style.display = '';
            tagStatusEl.textContent = 'Loading tag keys…';
        }
        tagKeysPromise = fetch(tagKeysUrl, {
            headers: { 'Accept': 'application/json' },
        })
            .then(r => r.json())
            .then(data => {
                tagKeys = Array.isArray(data.keys) ? data.keys : [];
                tagKeysLoaded = true;
                applyTagKeysToRows();
                if (tagStatusEl) tagStatusEl.style.display = 'none';
                return tagKeys;
            })
            .catch(() => {
                tagKeysPromise = null;
                if (tagStatusEl) {
                    tagStatusEl.style.display = '';
                    tagStatusEl.textContent = 'Could not load tag keys.';
                }
                return tagKeys;
            });
        return tagKeysPromise;
    }

    async function loadSamplesForKey(key) {
        if (!key) return [];
        if (tagSamples[key]) return tagSamples[key];
        try {
            const url = new URL(tagSamplesUrl, window.location.origin);
            url.searchParams.set('key', key);
            const res = await fetch(url, { headers: { 'Accept': 'application/json' } });
            const data = await res.json();
            tagSamples[key] = Array.isArray(data.samples) ? data.samples : [];
        } catch (_) {
            tagSamples[key] = [];
        }
        return tagSamples[key];
    }

    async function updateSuggestions(row) {
        const key = row.querySelector('.tag-key-input')?.value || '';
        const input = row.querySelector('.tag-value-input');
        const list = row.querySelector('datalist');
        if (!input || !list) return;
        list.innerHTML = '';
        const samples = await loadSamplesForKey(key);
        samples.forEach(v => {
            const opt = document.createElement('option');
            opt.value = v;
            list.appendChild(opt);
        });
    }

    function reindexRows() {
        if (!rowsEl) return;
        [...rowsEl.querySelectorAll('.tag-filter-row')].forEach((row, i) => {
            const keySel = row.querySelector('.tag-key-input');
            const valInput = row.querySelector('.tag-value-input');
            const list = row.querySelector('datalist');
            if (keySel) keySel.name = `tag_filters[${i}][key]`;
            if (valInput) {
                valInput.name = `tag_filters[${i}][value]`;
                if (list) {
                    list.id = `tag-suggestions-${i}`;
                    valInput.setAttribute('list', list.id);
                }
            }
        });
    }

    function bindRow(row) {
        row.querySelector('.tag-key-input')?.addEventListener('change', () => {
            updateSuggestions(row);
            refresh();
        });
        row.querySelector('.tag-key-input')?.addEventListener('focus', () => ensureTagKeys());
        row.querySelector('.tag-value-input')?.addEventListener('input', refresh);
        updateSuggestions(row);
    }

    function addRow() {
        ensureTagKeys().then(() => {
            const i = rowsEl.querySelectorAll('.tag-filter-row').length;
            const options = tagKeys.map(k => `<option value="${k}">${k}</option>`).join('');
            const wrap = document.createElement('div');
            wrap.className = 'tag-filter-row grid-2';
            wrap.style.marginBottom = '0.55rem';
            wrap.style.alignItems = 'end';
            wrap.innerHTML = `
                <div class="field" style="margin-bottom:0">
                    <label>Tag</label>
                    <select name="tag_filters[${i}][key]" class="tag-key-input">
                        <option value="">— none —</option>
                        ${options}
                    </select>
                </div>
                <div class="field" style="margin-bottom:0">
                    <label>Value</label>
                    <input type="text" name="tag_filters[${i}][value]" class="tag-value-input" list="tag-suggestions-${i}" placeholder="Type value…" autocomplete="off">
                    <datalist id="tag-suggestions-${i}"></datalist>
                </div>`;
            rowsEl.appendChild(wrap);
            bindRow(wrap);
            reindexRows();
        });
    }

    let userSearchTimer = null;

    function looksLikeEmail(value) {
        return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(String(value || '').trim());
    }

    function syncIndividualLookupFromSearch(q) {
        if (!lookupEl || !q) return;
        const trimmed = q.trim();
        if (!trimmed) return;
        lookupEl.value = trimmed;
        lookupEl.dispatchEvent(new Event('input', { bubbles: true }));
    }

    async function ensureUserOptions(q = '') {
        try {
            const url = new URL(userSearchUrl, window.location.origin);
            if (q) url.searchParams.set('q', q);
            url.searchParams.set('limit', '25');
            const res = await fetch(url, { headers: { 'Accept': 'application/json' } });
            const data = await res.json();
            if (!userSelectEl) return;
            const selected = userSelectEl.value;
            const users = Array.isArray(data.users) ? data.users : [];
            userSelectEl.innerHTML = '<option value="">— or type below —</option>' +
                users.map(u => `<option value="${u.id}">${u.label}</option>`).join('');
            if (users.length === 1) {
                userSelectEl.value = String(users[0].id);
                if (lookupEl && users[0].email) {
                    lookupEl.value = users[0].email;
                }
                userSelectEl.dispatchEvent(new Event('change', { bubbles: true }));
            } else if (selected && [...userSelectEl.options].some(o => o.value === selected)) {
                userSelectEl.value = selected;
            } else if (!users.length && looksLikeEmail(q)) {
                syncIndividualLookupFromSearch(q);
            }
        } catch (_) {
            if (looksLikeEmail(q)) {
                syncIndividualLookupFromSearch(q);
            }
        }
    }

    function shortGroupName(group) {
        if (!group) return 'Filter';
        if (group === 'Reach') return 'Reach';
        if (group.startsWith('Theme')) return 'Theme';
        return group;
    }

    function buildLocalExplanation() {
        if (currentMode() === 'individual') {
            return 'Sending to one person from the lookup below.';
        }

        const checked = segmentInputs().filter(i => i.checked);
        const osChecked = checked.filter(i => i.dataset.onesignal === '1');
        const tags = collectTags();

        if (osChecked.length) {
            const names = osChecked.map(i => i.dataset.label || i.value);
            if (names.length === 1) {
                return `You’ll send via OneSignal segment “${names[0]}” (membership resolved by OneSignal).`;
            }
            return `You’ll send via OneSignal segments ${names.slice(0, -1).join(', ')} or ${names[names.length - 1]} (OR’d by OneSignal).`;
        }

        const byGroup = {};
        checked.forEach(input => {
            const group = shortGroupName(input.dataset.group || 'Filter');
            const label = input.dataset.label || input.value;
            if (!byGroup[group]) byGroup[group] = [];
            byGroup[group].push(label);
        });

        const onlyAll = checked.length === 1 && checked[0].value === 'all' && tags.length === 0;
        if (onlyAll || (checked.length === 0 && tags.length === 0)) {
            return 'You’ll send to everyone (All).';
        }

        const clauses = Object.entries(byGroup)
            .filter(([group]) => group !== 'Reach')
            .map(([group, labels]) => {
                if (labels.length === 1) {
                    return `${group} is ${labels[0]}`;
                }
                return `${group} is ${labels.slice(0, -1).join(', ')} or ${labels[labels.length - 1]}`;
            });

        tags.forEach(tag => {
            clauses.push(`tag ${tag.key} = ${tag.value}`);
        });

        if (clauses.length === 0) {
            return 'You’ll send to everyone (All).';
        }

        if (clauses.length === 1) {
            return `You’ll send to people where ${clauses[0]}.`;
        }

        return `You’ll send to people who match all of these: ${clauses.join('; ')}.`;
    }

    function updateExplanation(serverLabel = '') {
        if (!explainEl) return;
        explainEl.textContent = buildLocalExplanation();
        if (labelEl && serverLabel) {
            labelEl.textContent = 'Rules: ' + serverLabel;
        }
    }

    async function refresh() {
        const mode = currentMode();
        syncModeUi();
        updateExplanation();
        labelEl.textContent = 'Updating count…';

        const body = mode === 'individual'
            ? {
                target_mode: 'individual',
                individual_lookup: lookupEl?.value || '',
                individual_user_id: userSelectEl?.value || null,
            }
            : {
                target_mode: 'segments',
                local_audience_id: document.getElementById('local-audience-id')?.value || null,
                segment_keys: (() => {
                    const keys = segmentInputs().filter(i => i.checked).map(i => i.value);
                    return keys.length ? keys : ['all'];
                })(),
                tag_filters: collectTags(),
            };

        if (mode === 'segments' && !body.segment_keys.length && !body.tag_filters.length) {
            countEl.textContent = '0';
            labelEl.textContent = 'Select at least one segment or tag filter.';
            updateExplanation();
            return;
        }

        try {
            const res = await fetch(previewUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrf,
                },
                body: JSON.stringify(body),
            });
            const data = await res.json();
            if (!res.ok) throw new Error(data.message || 'Preview failed');
            if (data.count_mode === 'onesignal' || data.count === null) {
                countEl.textContent = 'OneSignal';
            } else {
                countEl.textContent = new Intl.NumberFormat().format(data.count || 0);
            }
            updateExplanation(data.label || '');
            if (data.explain && explainEl) {
                explainEl.textContent = (explainEl.textContent ? explainEl.textContent + ' ' : '') + data.explain;
            }
            document.dispatchEvent(new CustomEvent('audience:changed', { detail: body }));
        } catch (e) {
            labelEl.textContent = e.message || 'Could not preview audience';
            updateExplanation();
        }
    }

    modeInputs().forEach(input => input.addEventListener('change', refresh));
    segmentInputs().forEach(input => input.addEventListener('change', (e) => {
        const changed = e.target;
        if (!changed) return;
        const isOs = changed.dataset.onesignal === '1';

        if (isOs && changed.checked) {
            segmentInputs().forEach(i => {
                if (i.dataset.onesignal !== '1') i.checked = false;
            });
            rowsEl?.querySelectorAll('.tag-key-input, .tag-value-input').forEach(el => {
                if (el.tagName === 'SELECT') el.value = '';
                else el.value = '';
            });
        } else if (!isOs && changed.checked) {
            segmentInputs().forEach(i => {
                if (i.dataset.onesignal === '1') i.checked = false;
            });
            if (changed.value === 'all') {
                segmentInputs().forEach(i => {
                    if (i !== changed && i.dataset.onesignal !== '1') i.checked = false;
                });
            } else {
                segmentInputs().forEach(i => {
                    if (i.value === 'all') i.checked = false;
                });
            }
        } else if (!segmentInputs().some(i => i.checked)) {
            const allChip = segmentInputs().find(i => i.value === 'all');
            if (allChip) allChip.checked = true;
        }
        refresh();
    }));
    rowsEl?.querySelectorAll('.tag-filter-row').forEach(bindRow);
    addBtn?.addEventListener('click', addRow);
    lookupEl?.addEventListener('input', () => {
        if (userSelectEl) userSelectEl.value = '';
        refresh();
    });
    userSelectEl?.addEventListener('change', () => {
        if (lookupEl) lookupEl.value = '';
        refresh();
    });
    userSearchEl?.addEventListener('input', () => {
        clearTimeout(userSearchTimer);
        userSearchTimer = setTimeout(() => ensureUserOptions(userSearchEl.value.trim()), 220);
    });
    userSearchEl?.addEventListener('focus', () => ensureUserOptions(userSearchEl.value.trim()));

    // Warm tag keys after first paint; samples load when a key is chosen.
    requestIdleCallback?.(() => ensureTagKeys()) || setTimeout(() => ensureTagKeys(), 50);

    syncModeUi();
    refresh();
})();
</script>
