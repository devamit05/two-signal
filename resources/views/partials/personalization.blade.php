{{-- Expects: $dataFeeds (from DataFeedCatalog::all), optional $propertyTokens --}}
@php
    $dataFeeds = $dataFeeds ?? \App\Support\DataFeedCatalog::all();
    $propertyTokens = $propertyTokens ?? \App\Support\DataFeedCatalog::basePropertyTokens();
    $openAdvanced = filled(old('onesignal_template_id'));
@endphp

<details
    class="panel"
    id="personalization-panel"
    style="background:var(--bg-2);box-shadow:none;margin:0 0 1.25rem"
    @if($openAdvanced) open @endif
>
    <summary class="personalization-summary">
        <span>
            <strong>Advanced dynamic values</strong>
            <span class="muted" style="font-weight:500;margin-left:0.35rem;font-size:0.86rem">
                Data feeds, raw tags, OneSignal template
            </span>
        </span>
    </summary>

    <div class="personalization-body">
        <p class="hint" style="margin-top:0">
            Click a chip to insert Liquid into the focused title/body field.
            Day-to-day shortcuts live under each title/body field — this section is for raw feeds and tags.
            Data Feeds are fetched by Twosignal at preview/send from BrickSearch
            (e.g. <code>@{{ data_feed.rewards.points }}</code> for Credits) — not via OneSignal.
            Lookup id order: <code>tags.firebase_uid</code> → <code>revenuecat_id</code> → <code>user_id</code>.
        </p>

        @forelse($dataFeeds as $feed)
            <div style="margin-bottom:1rem" data-feed-alias="{{ $feed['alias'] }}">
                <div style="display:flex;flex-wrap:wrap;align-items:baseline;gap:0.5rem;margin-bottom:0.45rem">
                    <strong>{{ $feed['name'] }}</strong>
                    <code style="font-size:0.78rem">data_feed.{{ $feed['alias'] }}</code>
                    <span class="muted" style="font-size:0.78rem">{{ $feed['method'] }}</span>
                </div>
                @if($feed['notes'])
                    <p class="hint" style="margin-top:0">{{ $feed['notes'] }}</p>
                @endif
                @if($feed['body'])
                    <pre style="margin:0.4rem 0 0.7rem;font-size:0.72rem;max-height:7rem">{{ json_encode($feed['body'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre>
                @endif
                <div class="liquid-chip-row">
                    @foreach($feed['fields'] as $field)
                        <button type="button" class="liquid-chip" data-liquid="{{ $field['liquid'] }}" title="{{ $field['liquid'] }}">
                            {{ $field['label'] }}
                        </button>
                    @endforeach
                    <button type="button" class="liquid-chip" data-liquid="{{ $feed['root_liquid'] }}" title="{{ $feed['root_liquid'] }}">
                        whole feed
                    </button>
                </div>
                <div class="field" style="margin:0.65rem 0 0;max-width:22rem">
                    <label for="custom-feed-path-{{ $feed['alias'] }}">Custom field path</label>
                    <div style="display:flex;gap:0.4rem">
                        <input
                            id="custom-feed-path-{{ $feed['alias'] }}"
                            type="text"
                            class="custom-feed-path"
                            data-alias="{{ $feed['alias'] }}"
                            placeholder="e.g. status_level"
                            autocomplete="off"
                        >
                        <button type="button" class="btn insert-custom-feed" data-alias="{{ $feed['alias'] }}">Insert</button>
                    </div>
                </div>
            </div>
        @empty
            <p class="muted">No Data Feeds configured. Add entries under <code>config/onesignal.php</code> → <code>data_feeds</code>.</p>
        @endforelse

        <div style="margin-top:0.5rem">
            <div style="font-size:0.72rem;font-weight:700;letter-spacing:0.07em;text-transform:uppercase;color:var(--muted);margin-bottom:0.45rem">
                Tags &amp; subscription
            </div>
            <div class="liquid-chip-row" id="property-token-chips">
                @foreach($propertyTokens as $token)
                    <button type="button" class="liquid-chip" data-liquid="{{ $token['liquid'] }}" title="{{ $token['group'] }} · {{ $token['liquid'] }}">
                        {{ $token['label'] }}
                    </button>
                @endforeach
            </div>
            <p class="hint" id="property-token-status" style="margin-top:0.45rem;display:none">Loading tag tokens…</p>
        </div>

        <div class="field" style="margin:1rem 0 0">
            <label for="onesignal_template_id">OneSignal template ID (optional)</label>
            <input
                id="onesignal_template_id"
                type="text"
                name="onesignal_template_id"
                value="{{ old('onesignal_template_id') }}"
                placeholder="Required for Data Feeds — template must have the feed attached"
                autocomplete="off"
            >
            <p class="hint">When set, the notification uses this template (<code>template_id</code>). Put Liquid in the OneSignal template, or leave title/body here as a fallback note in history.</p>
        </div>
    </div>
</details>

<style>
    #personalization-panel > summary {
        list-style: none;
        cursor: pointer;
        user-select: none;
        display: flex;
        align-items: center;
        gap: 0.55rem;
        font-size: 1.05rem;
    }
    #personalization-panel > summary::-webkit-details-marker { display: none; }
    #personalization-panel > summary::before {
        content: '▸';
        color: var(--muted);
        font-size: 0.85rem;
        line-height: 1;
        transition: transform 0.15s ease;
    }
    #personalization-panel[open] > summary::before { transform: rotate(90deg); }
    #personalization-panel .personalization-body {
        margin-top: 0.85rem;
        padding-top: 0.85rem;
        border-top: 1px solid var(--line);
    }
    .liquid-chip-row { display: flex; flex-wrap: wrap; gap: 0.4rem; }
    .liquid-chip {
        border: 1px solid var(--line);
        background: #fff;
        color: var(--ink);
        font: inherit;
        font-size: 0.8rem;
        font-weight: 600;
        padding: 0.35rem 0.65rem;
        border-radius: 999px;
        cursor: pointer;
    }
    .liquid-chip:hover { border-color: var(--accent); color: var(--accent); }
</style>

<script>
(() => {
    let lastEditor = document.querySelector('#heading-editor, #subject-editor, #body-editor');
    const panel = document.getElementById('personalization-panel');
    const chipsEl = document.getElementById('property-token-chips');
    const statusEl = document.getElementById('property-token-status');
    const tokensUrl = @json(route('tags.property-tokens'));
    let tokensLoaded = false;

    document.querySelectorAll('.chip-editor').forEach(el => {
        el.addEventListener('focus', () => { lastEditor = el; });
    });

    function insertChipInto(editor, key, label) {
        if (!editor) return;
        const wrap = editor.closest('[data-chip-field]');
        const insertBtn = wrap?.querySelector(`.dyn-insert-btn[data-key="${CSS.escape(key)}"]`);
        if (insertBtn) {
            insertBtn.click();
            return;
        }
        const input = wrap?.querySelector('.chip-field-value');
        if (input) {
            input.value = (input.value || '') + (input.value ? ' ' : '') + '{' + '{ ' + key + ' }}';
            if (window.initChipFields) {
                editor.dataset.ready = '';
                window.initChipFields();
            }
            input.dispatchEvent(new Event('input', { bubbles: true }));
        }
    }

    function bindChip(btn) {
        btn.addEventListener('click', () => {
            const liquid = btn.dataset.liquid || '';
            const match = liquid.match(/\{\{\s*([a-zA-Z0-9_.]+)/);
            const key = match?.[1] || btn.textContent.trim().toLowerCase().replace(/\s+/g, '_');
            const label = btn.textContent.trim();
            const editor = lastEditor || document.querySelector('.chip-editor');
            insertChipInto(editor, key, label);
        });
    }

    document.querySelectorAll('#personalization-panel .liquid-chip').forEach(bindChip);

    document.querySelectorAll('#personalization-panel .insert-custom-feed').forEach(btn => {
        btn.addEventListener('click', () => {
            const alias = btn.dataset.alias;
            const input = document.querySelector(`.custom-feed-path[data-alias="${alias}"]`);
            const path = (input?.value || '').trim().replace(/^\.+/, '');
            if (!path) {
                input?.focus();
                return;
            }
            const key = 'data_feed.' + alias + '.' + path;
            const editor = lastEditor || document.querySelector('.chip-editor');
            insertChipInto(editor, key, path);
        });
    });

    const loadTokens = () => {
        if (tokensLoaded) return;
        tokensLoaded = true;
        if (statusEl) statusEl.style.display = '';
        fetch(tokensUrl, { headers: { 'Accept': 'application/json' } })
            .then(r => r.json())
            .then(data => {
                const tokens = Array.isArray(data.tokens) ? data.tokens : [];
                if (!chipsEl) return;
                const existing = new Set(
                    [...chipsEl.querySelectorAll('.liquid-chip')].map(b => b.dataset.liquid)
                );
                tokens.forEach(token => {
                    if (existing.has(token.liquid)) return;
                    const btn = document.createElement('button');
                    btn.type = 'button';
                    btn.className = 'liquid-chip';
                    btn.dataset.liquid = token.liquid;
                    btn.title = `${token.group} · ${token.liquid}`;
                    btn.textContent = token.label;
                    chipsEl.appendChild(btn);
                    bindChip(btn);
                });
                if (statusEl) statusEl.remove();
            })
            .catch(() => {
                if (statusEl) statusEl.textContent = 'Could not load tag tokens.';
            });
    };

    panel?.addEventListener('toggle', () => {
        if (panel.open) loadTokens();
    });
    if (panel?.open) loadTokens();
})();
</script>
