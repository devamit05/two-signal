{{-- Expects: $previewUsers, optional $previewUserId, $channel (push|email) --}}
@php
    $previewUsers = $previewUsers ?? collect();
    $previewUserId = old('preview_user_id', $previewUserId ?? $previewUsers->first()?->id);
    $channel = $channel ?? 'push';
@endphp

<div class="panel" id="message-preview-panel">
    <div class="preview-heading">
        <h2>Preview</h2>
        <button type="button" class="btn" id="refresh-preview">Refresh preview</button>
    </div>
    <p class="hint" style="margin-top:0">
        Live preview with dynamic values filled for a sample user from your current audience.
        Supports tags like Name and Credits — they appear as chips in the composer.
    </p>

    <div class="field" style="max-width:28rem">
        <label for="preview_user_search">Search preview user</label>
        <input
            id="preview_user_search"
            type="search"
            placeholder="Name, email, or ID…"
            autocomplete="off"
        >
    </div>
    <div class="field" style="max-width:28rem">
        <label for="preview_user_id">Preview as</label>
        <select id="preview_user_id" name="preview_user_id">
            @forelse($previewUsers as $u)
                <option value="{{ $u->id }}" @selected((int) $previewUserId === (int) $u->id)>
                    {{ $u->displayName() }}
                    @if(!empty($u->tags['bs_email'])) — {{ $u->tags['bs_email'] }} @endif
                </option>
            @empty
                <option value="">No users available</option>
            @endforelse
        </select>
    </div>

    <div id="preview-context" class="preview-context hint" style="margin-bottom:0.75rem;display:none"></div>
    <div id="preview-status" class="hint" style="margin-bottom:0.75rem"></div>
    <div id="preview-feed-status" class="hint" style="margin-bottom:0.75rem"></div>

    @if($channel === 'push')
        <div class="preview-device">
            <div class="preview-push">
                <div class="preview-push-app">BrickSearch</div>
                <div class="preview-push-title" id="preview-heading">Title</div>
                <div class="preview-push-body" id="preview-body">Message</div>
                <div class="preview-push-image" id="preview-image-wrap" hidden>
                    <img id="preview-image" alt="">
                </div>
            </div>
        </div>
        <p class="hint" id="preview-url-wrap" style="display:none;margin-top:0.75rem">
            Launch URL: <code id="preview-url"></code>
        </p>
    @else
        <div class="preview-email">
            <div class="preview-email-meta">
                <div><span class="muted">Subject</span></div>
                <div class="preview-email-subject" id="preview-subject">Subject</div>
            </div>
            <div class="preview-email-body" id="preview-body">
                <p class="muted" id="preview-body-empty">Body</p>
                <iframe id="preview-email-frame" title="Email preview" sandbox="allow-same-origin" hidden></iframe>
            </div>
        </div>

        <div class="preview-test-send" id="preview-test-send">
            <label for="test_email_to">Send this preview as a test email</label>
            <div class="preview-test-row">
                <input
                    id="test_email_to"
                    type="email"
                    placeholder="you@example.com"
                    value="{{ auth()->user()?->email }}"
                    autocomplete="email"
                >
                <button type="button" class="btn primary" id="send-test-email">Send test</button>
            </div>
            <p class="hint" id="test-email-status" style="margin:0.4rem 0 0" role="status"></p>
            <p class="hint" style="margin:0.25rem 0 0">
                Sent to this one address only, filled in as the “Preview as” user and prefixed with [Test]. It is not added to send history.
            </p>
        </div>
    @endif

    <p id="preview-unresolved" class="hint" style="margin:0.75rem 0 0;color:var(--warn);display:none"></p>
</div>

<style>
    .preview-device {
        max-width: 26rem;
        margin-top: 0.5rem;
    }
    .preview-push {
        background: #1c1c1e;
        color: #f2f2f7;
        border-radius: 16px;
        padding: 0.85rem 1rem;
        box-shadow: 0 10px 30px rgba(0,0,0,0.18);
        font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
    }
    .preview-push-app {
        font-size: 0.72rem;
        text-transform: uppercase;
        letter-spacing: 0.06em;
        color: #aeaeb2;
        margin-bottom: 0.35rem;
    }
    .preview-push-title {
        font-weight: 700;
        font-size: 0.95rem;
        margin-bottom: 0.2rem;
        white-space: pre-wrap;
        word-break: break-word;
    }
    .preview-push-body {
        font-size: 0.9rem;
        color: #d1d1d6;
        white-space: pre-wrap;
        word-break: break-word;
    }
    .preview-push-image {
        margin-top: 0.65rem;
        margin-left: -1rem;
        margin-right: -1rem;
        margin-bottom: -0.85rem;
        overflow: hidden;
        border-radius: 0 0 16px 16px;
    }
    .preview-push-image img {
        display: block;
        width: 100%;
        height: auto;
        max-height: 10rem;
        object-fit: cover;
    }
    .preview-email {
        border: 1px solid var(--line);
        border-radius: 10px;
        background: #fff;
        overflow: hidden;
    }
    .preview-email-meta {
        padding: 0.85rem 1rem;
        border-bottom: 1px solid var(--line);
        background: var(--bg-2);
    }
    .preview-email-subject {
        font-weight: 700;
        font-size: 1.05rem;
        margin-top: 0.2rem;
        white-space: pre-wrap;
        word-break: break-word;
    }
    .preview-heading {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 0.75rem;
        margin-bottom: 0.95rem;
    }
    .panel .preview-heading h2 { margin: 0; }
    .preview-email-body {
        padding: 0;
        min-height: 8rem;
        word-break: break-word;
    }
    #preview-body-empty { margin: 0; padding: 1rem; }
    #preview-email-frame {
        width: 100%;
        min-height: 28rem;
        border: 0;
        background: #fff;
    }
    #preview-email-frame:not([hidden]) { display: block; }
    .preview-email-body img { max-width: 100%; height: auto; }
    .preview-email-body th,
    .preview-email-body td {
        border-bottom: 0;
    }
    .preview-context {
        font-size: 0.88rem;
        line-height: 1.5;
        padding: 0.65rem 0.75rem;
        border-radius: 8px;
        background: var(--bg-2);
        border: 1px solid var(--line);
    }
    .preview-context strong { font-weight: 650; }
    .preview-test-send {
        margin-top: 1rem;
        max-width: 28rem;
    }
    .preview-test-row {
        display: flex;
        gap: 0.5rem;
        align-items: center;
    }
    .preview-test-row input { flex: 1; }
    .preview-test-ok { color: var(--accent); }
    .preview-test-err { color: var(--danger); }
</style>

<script>
(() => {
    const previewUrl = @json(route('message.preview'));
    const userSearchUrl = @json(route('users.search'));
    const csrf = @json(csrf_token());
    const channel = @json($channel);
    const userEl = document.getElementById('preview_user_id');
    const searchEl = document.getElementById('preview_user_search');
    const individualUserEl = document.getElementById('individual_user_id');
    const individualLookupEl = document.getElementById('individual_lookup');
    const contextEl = document.getElementById('preview-context');
    const statusEl = document.getElementById('preview-status');
    const feedStatusEl = document.getElementById('preview-feed-status');
    const unresolvedEl = document.getElementById('preview-unresolved');
    const refreshBtn = document.getElementById('refresh-preview');
    const headingEl = document.getElementById('preview-heading');
    const subjectEl = document.getElementById('preview-subject');
    const bodyEl = document.getElementById('preview-body');
    const bodyEmptyEl = document.getElementById('preview-body-empty');
    const emailFrame = document.getElementById('preview-email-frame');
    const urlEl = document.getElementById('preview-url');
    const urlWrap = document.getElementById('preview-url-wrap');
    const imageWrap = document.getElementById('preview-image-wrap');
    const imageEl = document.getElementById('preview-image');

    let timer = null;
    let searchTimer = null;
    let previewSeq = 0;
    let lastResolvedPreviewUserId = null;

    function currentTargetMode() {
        return document.querySelector('.target-mode-input:checked')?.value || 'segments';
    }

    function collectTags() {
        const rowsEl = document.getElementById('tag-filter-rows');
        if (!rowsEl) return [];
        return [...rowsEl.querySelectorAll('.tag-filter-row')].map(row => ({
            key: row.querySelector('.tag-key-input')?.value || '',
            value: (row.querySelector('.tag-value-input')?.value || '').trim(),
        })).filter(t => t.key && t.value);
    }

    function collectAudience() {
        if (currentTargetMode() === 'individual') {
            return {
                target_mode: 'individual',
                individual_lookup: individualLookupEl?.value?.trim() || '',
                individual_user_id: individualUserEl?.value || null,
            };
        }
        const keys = [...document.querySelectorAll('.segment-input')]
            .filter(i => i.checked)
            .map(i => i.value);
        return {
            target_mode: 'segments',
            local_audience_id: document.getElementById('local-audience-id')?.value || null,
            segment_keys: keys.length ? keys : ['all'],
            tag_filters: collectTags(),
        };
    }

    function appendAudienceParams(url) {
        const audience = collectAudience();
        Object.entries(audience).forEach(([key, value]) => {
            if (value === null || value === '') return;
            if (key === 'segment_keys' && Array.isArray(value)) {
                value.forEach(v => url.searchParams.append('segment_keys[]', v));
                return;
            }
            if (key === 'tag_filters' && Array.isArray(value)) {
                value.forEach((row, i) => {
                    url.searchParams.set(`tag_filters[${i}][key]`, row.key);
                    url.searchParams.set(`tag_filters[${i}][value]`, row.value);
                });
                return;
            }
            url.searchParams.set(key, String(value));
        });
    }

    function sourceValue(id) {
        return document.getElementById(id)?.value || '';
    }

    function setText(el, text, fallback) {
        if (!el) return;
        el.textContent = text || fallback || '';
    }

    function hasCopy() {
        return !!(sourceValue('heading') || sourceValue('subject') || sourceValue('body') || sourceValue('url') || sourceValue('youtube_url') || sourceValue('image_url'));
    }

    function recipientLookup() {
        if (currentTargetMode() === 'individual') {
            return individualLookupEl?.value?.trim() || '';
        }
        return '';
    }

    function syncPreviewUserFromRecipient() {
        if (!userEl) return;
        if (currentTargetMode() === 'individual') {
            if (individualUserEl?.value && [...userEl.options].some(o => o.value === individualUserEl.value)) {
                userEl.value = individualUserEl.value;
            } else if (lastResolvedPreviewUserId && [...userEl.options].some(o => o.value === String(lastResolvedPreviewUserId))) {
                userEl.value = String(lastResolvedPreviewUserId);
            }
            return;
        }
        if (individualUserEl?.value && [...userEl.options].some(o => o.value === individualUserEl.value)) {
            userEl.value = individualUserEl.value;
        } else if (lastResolvedPreviewUserId && [...userEl.options].some(o => o.value === String(lastResolvedPreviewUserId))) {
            userEl.value = String(lastResolvedPreviewUserId);
        }
    }

    function previewUserIdForPayload() {
        if (currentTargetMode() === 'individual') {
            if (individualUserEl?.value) {
                return Number(individualUserEl.value);
            }
            return lastResolvedPreviewUserId;
        }
        if (userEl?.value) {
            return Number(userEl.value);
        }
        return lastResolvedPreviewUserId;
    }

    function audiencePayload() {
        const audience = collectAudience();
        if (currentTargetMode() === 'individual' && ! audience.individual_user_id && lastResolvedPreviewUserId) {
            audience.individual_user_id = lastResolvedPreviewUserId;
        }
        return audience;
    }

    function renderContextSample(sample, user) {
        if (!contextEl) return;
        if (!user && !sample?.name) {
            contextEl.style.display = 'none';
            contextEl.textContent = '';
            return;
        }
        const lines = [];
        if (user?.name || sample?.name) {
            lines.push(`<strong>Preview as</strong> ${user?.name || sample?.name}`);
        }
        if (sample?.credits != null && sample.credits !== '') {
            lines.push(`<strong>Credits</strong> ${Number(sample.credits).toLocaleString()}`);
        }
        if (sample?.plan) {
            lines.push(`<strong>Plan</strong> ${sample.plan}`);
        }
        if (sample?.plan_started || sample?.plan_expires) {
            const dates = [sample.plan_started, sample.plan_expires].filter(Boolean).join(' → ');
            if (dates) lines.push(`<strong>Subscription</strong> ${dates}`);
        }
        if (sample?.statement_period) {
            lines.push(`<strong>Statement period</strong> ${sample.statement_period}`);
        } else if (sample?.statement_period_from || sample?.statement_period_to) {
            const range = [sample.statement_period_from, sample.statement_period_to].filter(Boolean).join(' – ');
            if (range) lines.push(`<strong>Statement period</strong> ${range}`);
        }
        if (!lines.length) {
            contextEl.style.display = 'none';
            contextEl.innerHTML = '';
            return;
        }
        contextEl.style.display = '';
        contextEl.innerHTML = lines.join('<br>');
    }

    async function searchUsers(q = '') {
        try {
            const url = new URL(userSearchUrl, window.location.origin);
            if (q) url.searchParams.set('q', q);
            url.searchParams.set('limit', '25');
            appendAudienceParams(url);
            const res = await fetch(url, { headers: { 'Accept': 'application/json' } });
            const data = await res.json();
            if (!userEl) return;
            const selected = userEl.value
                || (lastResolvedPreviewUserId ? String(lastResolvedPreviewUserId) : '');
            const users = Array.isArray(data.users) ? data.users : [];
            if (!users.length) {
                if (!selected) {
                    userEl.innerHTML = '<option value="">No users available</option>';
                }
                return;
            }
            const opts = users.map(u => `<option value="${u.id}">${u.label}</option>`).join('');
            userEl.innerHTML = opts || userEl.innerHTML;
            if (selected && [...userEl.options].some(o => o.value === selected)) {
                userEl.value = selected;
            }
        } catch (_) {
            // keep existing options
        }
    }

    function setStatus(text) {
        if (!statusEl) return;
        statusEl.textContent = text || '';
    }

    function emailSrcdoc(html) {
        return '<!DOCTYPE html><html><head><meta charset="utf-8">'
            + '<style>html,body{margin:0;padding:0;background:#fff} body{padding:16px;font-family:Arial,Helvetica,sans-serif;color:#1c2430} img{max-width:100%;height:auto}</style>'
            + '</head><body>' + html + '</body></html>';
    }

    function showEmailPreview(html, seq) {
        const markup = (html || '').trim();
        if (!emailFrame) {
            if (bodyEl) bodyEl.innerHTML = markup || '<p class="muted">Body</p>';
            return;
        }
        if (!markup) {
            emailFrame.hidden = true;
            emailFrame.removeAttribute('srcdoc');
            if (bodyEmptyEl) bodyEmptyEl.hidden = false;
            return;
        }
        if (bodyEmptyEl) bodyEmptyEl.hidden = true;
        emailFrame.hidden = false;
        emailFrame.onload = () => {
            if (seq !== previewSeq) return;
            try {
                const doc = emailFrame.contentDocument;
                const height = doc?.documentElement?.scrollHeight || 0;
                if (height) emailFrame.style.height = Math.max(height, 280) + 'px';
            } catch (_) {}
        };
        emailFrame.srcdoc = emailSrcdoc(markup);
    }

    async function refresh() {
        window.initChipFields?.();
        syncPreviewUserFromRecipient();
        const lookup = recipientLookup();
        const userId = previewUserIdForPayload();
        if (!hasCopy() && !userId && !lookup) {
            setStatus('');
            return;
        }

        const seq = ++previewSeq;
        setStatus('Updating preview…');
        if (refreshBtn) refreshBtn.disabled = true;

        try {
            const payload = {
                ...audiencePayload(),
                user_id: userId,
                lookup: lookup || null,
                channel,
                heading: sourceValue('heading'),
                subject: sourceValue('subject'),
                body: sourceValue('body'),
                url: sourceValue('url'),
                youtube_url: sourceValue('youtube_url'),
            };
            const res = await fetch(previewUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrf,
                },
                body: JSON.stringify(payload),
            });
            const data = await res.json();
            if (!res.ok) throw new Error(data.message || 'Preview failed');
            if (seq !== previewSeq) {
                return;
            }
            setStatus('');

            if (data.user?.id) {
                lastResolvedPreviewUserId = data.user.id;
            }

            if (data.user?.id && userEl) {
                const labelParts = [data.user.name, data.user.email].filter(Boolean);
                const label = labelParts.join(' — ');
                if (![...userEl.options].some(o => o.value === String(data.user.id))) {
                    userEl.insertAdjacentHTML('beforeend', `<option value="${data.user.id}">${label}</option>`);
                }
                userEl.value = String(data.user.id);
            }

            renderContextSample(data.context_sample || {}, data.user || null);

            const rendered = data.rendered || {};
            if (channel === 'push') {
                setText(headingEl, rendered.heading, 'Title');
                setText(bodyEl, rendered.body, 'Message');
                if (urlWrap && urlEl) {
                    if (rendered.url) {
                        urlWrap.style.display = '';
                        urlEl.textContent = rendered.url;
                    } else {
                        urlWrap.style.display = 'none';
                    }
                }
                if (imageWrap && imageEl) {
                    const imageUrl = sourceValue('image_url').trim();
                    if (/^https:\/\//i.test(imageUrl)) {
                        imageEl.src = imageUrl;
                        imageWrap.hidden = false;
                    } else {
                        imageWrap.hidden = true;
                        imageEl.removeAttribute('src');
                    }
                }
            } else {
                setText(subjectEl, rendered.subject, 'Subject');
                showEmailPreview(rendered.body, seq);
            }

            if (feedStatusEl) {
                const parts = Object.entries(data.feed_status || {}).map(([alias, status]) => `${alias}: ${status}`);
                feedStatusEl.textContent = parts.length
                    ? ('Data feed · ' + parts.join(' · '))
                    : '';
            }

            if (unresolvedEl) {
                const missing = data.unresolved || [];
                if (missing.length) {
                    unresolvedEl.style.display = '';
                    unresolvedEl.textContent = 'Unresolved: ' + missing.map(m => '{' + '{ ' + m + ' }}').join(', ');
                } else {
                    unresolvedEl.style.display = 'none';
                    unresolvedEl.textContent = '';
                }
            }
        } catch (e) {
            if (seq !== previewSeq) return;
            const message = e.message || 'Could not preview message';
            setStatus(message);
            if (unresolvedEl) {
                unresolvedEl.style.display = '';
                unresolvedEl.textContent = message;
            }
        } finally {
            if (seq === previewSeq && refreshBtn) refreshBtn.disabled = false;
        }
    }

    function schedule() {
        clearTimeout(timer);
        timer = setTimeout(refresh, 220);
    }

    ['heading', 'subject', 'body', 'url', 'youtube_url', 'image_url'].forEach(id => {
        document.getElementById(id)?.addEventListener('input', schedule);
    });
    userEl?.addEventListener('change', refresh);
    individualUserEl?.addEventListener('change', () => {
        syncPreviewUserFromRecipient();
        refresh();
    });
    individualLookupEl?.addEventListener('input', schedule);
    document.getElementById('individual_user_search')?.addEventListener('input', () => {
        if (currentTargetMode() !== 'individual') return;
        schedule();
    });
    searchEl?.addEventListener('input', () => {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(() => searchUsers(searchEl.value.trim()).then(refresh), 220);
    });
    searchEl?.addEventListener('focus', () => searchUsers(searchEl.value.trim()));
    document.addEventListener('audience:changed', () => {
        schedule();
    });
    syncPreviewUserFromRecipient();
    imageEl?.addEventListener('error', () => {
        if (imageWrap) imageWrap.hidden = true;
    });

    // Re-run after Liquid chip inserts (they dispatch input).
    document.addEventListener('input', (e) => {
        if (['heading', 'subject', 'body', 'url', 'youtube_url', 'image_url'].includes(e.target?.id)
            || e.target?.classList?.contains('chip-editor')) {
            schedule();
        }
    });
    refreshBtn?.addEventListener('click', refresh);

    const testToEl = document.getElementById('test_email_to');
    const testBtn = document.getElementById('send-test-email');
    const testStatusEl = document.getElementById('test-email-status');

    function setTestStatus(text, ok) {
        if (!testStatusEl) return;
        testStatusEl.textContent = text || '';
        testStatusEl.classList.toggle('preview-test-ok', !!text && ok === true);
        testStatusEl.classList.toggle('preview-test-err', !!text && ok === false);
    }

    async function sendTestEmail() {
        const to = testToEl?.value?.trim() || '';
        if (!to) {
            setTestStatus('Enter an email address first.', false);
            testToEl?.focus();
            return;
        }
        window.initChipFields?.();
        if (!sourceValue('subject').trim() || !sourceValue('body').trim()) {
            setTestStatus('Add a subject and body before sending a test.', false);
            return;
        }

        testBtn.disabled = true;
        setTestStatus('Sending…');
        try {
            const res = await fetch(@json(route('email.test')), {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrf,
                },
                body: JSON.stringify({
                    to,
                    subject: sourceValue('subject'),
                    body: sourceValue('body'),
                    from_name: sourceValue('from_name'),
                    youtube_url: sourceValue('youtube_url'),
                    preview_user_id: previewUserIdForPayload(),
                }),
            });
            const data = await res.json().catch(() => ({}));
            if (!res.ok) {
                const first = data.errors ? Object.values(data.errors).flat()[0] : null;
                throw new Error(first || data.message || 'Could not send test email');
            }
            setTestStatus(data.message || 'Test email sent.', true);
        } catch (e) {
            setTestStatus(e.message || 'Could not send test email', false);
        } finally {
            testBtn.disabled = false;
        }
    }

    testBtn?.addEventListener('click', sendTestEmail);
    testToEl?.addEventListener('keydown', (e) => {
        if (e.key === 'Enter') {
            e.preventDefault();
            sendTestEmail();
        }
    });

    window.initChipFields?.();
    if (hasCopy() || userEl?.value || recipientLookup()) {
        refresh();
    }
})();
</script>
