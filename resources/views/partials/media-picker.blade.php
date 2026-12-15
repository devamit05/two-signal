{{-- Media library picker modal. Call window.openMediaPicker(asset => { ... }) --}}
@once
<div class="media-modal" id="media-picker" hidden role="dialog" aria-modal="true" aria-label="Media library">
    <div class="media-modal-box">
        <div class="media-modal-head">
            <h2 style="margin:0">Media library</h2>
            <button type="button" class="btn" data-media-close>Close</button>
        </div>
        <div class="media-modal-tools">
            <input type="search" id="media-picker-search" placeholder="Search by name…" autocomplete="off">
            <label class="btn primary" style="margin:0;cursor:pointer">
                Upload
                <input type="file" id="media-picker-upload" accept="image/jpeg,image/png,image/gif,image/webp" multiple hidden>
            </label>
            <a class="btn" href="{{ route('media.index') }}" target="_blank" rel="noopener">Manage</a>
        </div>
        <p class="hint" id="media-picker-status" style="margin:0 0 0.5rem"></p>
        <div class="media-picker-grid" id="media-picker-grid"></div>
    </div>
</div>

<style>
    .media-modal {
        position: fixed;
        inset: 0;
        z-index: 1000;
        display: flex;
        align-items: center;
        justify-content: center;
        padding: 1.5rem;
        background: rgba(0, 0, 0, 0.45);
    }
    .media-modal[hidden] { display: none; }
    .media-modal-box {
        width: min(54rem, 100%);
        max-height: 100%;
        overflow-y: auto;
        background: #fff;
        border-radius: 14px;
        padding: 1.1rem 1.2rem 1.3rem;
        box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
    }
    .media-modal-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        margin-bottom: 0.85rem;
    }
    .media-modal-tools {
        display: flex;
        flex-wrap: wrap;
        gap: 0.5rem;
        align-items: center;
        margin-bottom: 0.75rem;
    }
    .media-modal-tools input[type="search"] { flex: 1; min-width: 12rem; }
    .media-picker-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(8.5rem, 1fr));
        gap: 0.65rem;
    }
    .media-picker-item {
        border: 1px solid var(--line);
        border-radius: 8px;
        background: #fff;
        padding: 0;
        cursor: pointer;
        overflow: hidden;
        text-align: left;
        font: inherit;
    }
    .media-picker-item:hover { border-color: var(--accent); }
    .media-picker-item img {
        display: block;
        width: 100%;
        aspect-ratio: 4 / 3;
        object-fit: cover;
        background: var(--bg-2);
    }
    .media-picker-item span {
        display: block;
        padding: 0.3rem 0.5rem;
        font-size: 0.75rem;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }
</style>

<script>
(() => {
    if (window.openMediaPicker) return;

    const listUrl = @json(route('media.list'));
    const uploadUrl = @json(route('media.store'));
    const csrf = @json(csrf_token());

    let onPick = null;
    let searchTimer = null;

    const modal = () => document.getElementById('media-picker');
    const grid = () => document.getElementById('media-picker-grid');
    const status = () => document.getElementById('media-picker-status');

    function setStatus(text) {
        const el = status();
        if (el) el.textContent = text || '';
    }

    function render(assets) {
        const el = grid();
        el.innerHTML = '';
        assets.forEach(asset => {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'media-picker-item';
            btn.title = asset.name;
            const img = document.createElement('img');
            img.src = asset.url;
            img.alt = asset.alt || asset.name;
            img.loading = 'lazy';
            const label = document.createElement('span');
            label.textContent = asset.name;
            btn.append(img, label);
            btn.addEventListener('click', () => {
                const cb = onPick;
                close();
                if (cb) cb(asset);
            });
            el.appendChild(btn);
        });
    }

    async function load(q = '') {
        setStatus('Loading…');
        try {
            const url = new URL(listUrl, window.location.origin);
            if (q) url.searchParams.set('q', q);
            const res = await fetch(url, { headers: { 'Accept': 'application/json' } });
            if (!res.ok) throw new Error('Could not load the library');
            const data = await res.json();
            render(data.assets || []);
            setStatus((data.assets || []).length ? '' : (q ? 'No images match that search.' : 'No images yet — upload one.'));
        } catch (e) {
            setStatus(e.message || 'Could not load the library');
        }
    }

    async function upload(files) {
        if (!files.length) return;
        setStatus('Uploading…');
        const body = new FormData();
        [...files].forEach(f => body.append('files[]', f));
        try {
            const res = await fetch(uploadUrl, {
                method: 'POST',
                headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
                body,
            });
            const data = await res.json().catch(() => ({}));
            if (!res.ok) {
                const first = data.errors ? Object.values(data.errors).flat()[0] : null;
                throw new Error(first || data.message || 'Upload failed');
            }
            await load(document.getElementById('media-picker-search').value.trim());
        } catch (e) {
            setStatus(e.message || 'Upload failed');
        }
    }

    function close() {
        const el = modal();
        if (el) el.hidden = true;
        onPick = null;
    }

    function ensureMounted() {
        const el = modal();
        if (el.parentElement !== document.body) {
            // Lift out of any <form> so search/upload never submit the composer.
            document.body.appendChild(el);
            el.addEventListener('click', (e) => {
                if (e.target === el || e.target.closest('[data-media-close]')) close();
            });
            const search = el.querySelector('#media-picker-search');
            search.addEventListener('input', () => {
                clearTimeout(searchTimer);
                searchTimer = setTimeout(() => load(search.value.trim()), 220);
            });
            search.addEventListener('keydown', (e) => {
                if (e.key === 'Enter') e.preventDefault();
            });
            const file = el.querySelector('#media-picker-upload');
            file.addEventListener('change', () => {
                upload(file.files).finally(() => { file.value = ''; });
            });
            document.addEventListener('keydown', (e) => {
                if (e.key === 'Escape' && !el.hidden) close();
            });
        }
        return el;
    }

    window.openMediaPicker = (callback) => {
        const el = ensureMounted();
        onPick = callback;
        el.hidden = false;
        el.querySelector('#media-picker-search').value = '';
        load();
    };

    // <button data-media-target="some_input_id"> fills that input with the chosen image URL.
    document.addEventListener('click', (e) => {
        const btn = e.target.closest('[data-media-target]');
        if (!btn) return;
        const input = document.getElementById(btn.dataset.mediaTarget);
        if (!input) return;
        window.openMediaPicker((asset) => {
            input.value = asset.url;
            input.dispatchEvent(new Event('input', { bubbles: true }));
        });
    });
})();
</script>
@endonce
