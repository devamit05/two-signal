{{-- Body/title insert buttons for configured dynamic values --}}
@php
    $dynamicValues = $dynamicValues ?? \App\Support\DynamicValueCatalog::active();
    $targetId = $targetId ?? 'body';
@endphp

<div class="dyn-insert" data-target="{{ $targetId }}">
    <div class="dyn-insert-label">
        Insert dynamic value
        <a href="{{ route('dynamic-values.index') }}" class="muted" style="font-weight:500;margin-left:0.35rem">Manage</a>
    </div>
    <div class="liquid-chip-row">
        @forelse($dynamicValues as $value)
            <button
                type="button"
                class="liquid-chip dyn-insert-btn"
                data-liquid="{{ $value->liquid() }}"
                title="{{ $value->liquid() }} → {{ $value->source }}"
            >
                {{ $value->label }}
            </button>
        @empty
            <span class="muted" style="font-size:0.85rem">No active values — <a href="{{ route('dynamic-values.index') }}">set them up</a></span>
        @endforelse
    </div>
</div>

@once
<style>
    .dyn-insert { margin: 0.45rem 0 0.85rem; }
    .dyn-insert-label {
        font-size: 0.72rem;
        font-weight: 700;
        letter-spacing: 0.06em;
        text-transform: uppercase;
        color: var(--muted);
        margin-bottom: 0.4rem;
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
    if (window.__dynInsertBound) return;
    window.__dynInsertBound = true;

    function insertAtCursor(el, text) {
        if (!el) return;
        el.focus();
        const start = el.selectionStart ?? el.value.length;
        const end = el.selectionEnd ?? el.value.length;
        el.value = el.value.slice(0, start) + text + el.value.slice(end);
        const pos = start + text.length;
        el.setSelectionRange?.(pos, pos);
        el.dispatchEvent(new Event('input', { bubbles: true }));
    }

    document.addEventListener('click', (e) => {
        const btn = e.target.closest('.dyn-insert-btn');
        if (!btn) return;
        const wrap = btn.closest('.dyn-insert');
        const targetId = wrap?.dataset.target || 'body';
        const el = document.getElementById(targetId);
        insertAtCursor(el, btn.dataset.liquid || '');
    });
})();
</script>
@endonce
