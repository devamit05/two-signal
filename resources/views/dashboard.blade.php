@extends('layouts.app')

@section('title', 'Overview')

@section('content')
    @include('partials.composer-assistant')

    <h2 class="overview-heading">Messaging overview</h2>
    <p class="lede">Manage OneSignal push notifications and emails from Twosignal. Local history is stored in your database; live stats come from the OneSignal API.</p>

    <div class="actions">
        <a class="btn push" href="{{ route('push.create') }}">New push</a>
        <a class="btn email" href="{{ route('email.create') }}">New email</a>
        <a class="btn" href="{{ route('segments.index') }}">Segments</a>
        <a class="btn" href="{{ route('users.index') }}">Browse users</a>
        <a class="btn" href="{{ route('journeys.index') }}">Journeys</a>
        <a class="btn" href="{{ route('history.index') }}">View history</a>
    </div>

    @if($apiError)
        <div class="flash err">OneSignal API: {{ $apiError }}</div>
    @endif

    <div class="stats">
        <div class="stat">
            <div class="label">Push campaigns</div>
            <div class="value">{{ $stats['push_sent'] }}</div>
        </div>
        <div class="stat">
            <div class="label">Email campaigns</div>
            <div class="value">{{ $stats['email_sent'] }}</div>
        </div>
        <div class="stat">
            <div class="label">App users</div>
            <div class="value">{{ number_format($stats['users']) }}</div>
        </div>
        <div class="stat">
            <div class="label">Subscribers</div>
            <div class="value">{{ number_format($stats['subscribers']) }}</div>
        </div>
    </div>
    <p class="hint" style="margin-top:-0.75rem;margin-bottom:1.25rem">
        <a href="{{ route('points-events.index') }}">Points queue</a>
        · {{ number_format($stats['points_pending']) }} pending deposit {{ \Illuminate\Support\Str::plural('event', $stats['points_pending']) }}
    </p>

    @if($app)
        <div class="panel">
            <h2>Connected app</h2>
            <p style="margin:0"><strong>{{ $app['name'] ?? 'OneSignal app' }}</strong></p>
            <p class="muted" style="margin:0.35rem 0 0">
                Players: {{ number_format($app['players'] ?? 0) }}
                · Messageable: {{ number_format($app['messageable_players'] ?? 0) }}
                · ID: <code>{{ $app['id'] ?? config('onesignal.app_id') }}</code>
            </p>
        </div>
    @endif

    <div class="grid-2">
        <div class="panel">
            <h2>Local send history</h2>
            @forelse($localRecent as $item)
                <div style="padding:0.55rem 0;border-bottom:1px solid var(--line)">
                    <a href="{{ route('history.show', $item) }}">{{ $item->name ?: ($item->heading ?: $item->subject) }}</a>
                    <div class="muted" style="font-size:0.8rem;margin-top:0.2rem">
                        <span class="pill {{ $item->channel }}">{{ $item->channel }}</span>
                        <span class="pill {{ $item->status }}">{{ $item->status }}</span>
                        · {{ $item->created_at?->diffForHumans() }}
                    </div>
                </div>
            @empty
                <p class="muted" style="margin:0">No local campaigns yet. Compose a push or email to get started.</p>
            @endforelse
        </div>

        <div class="panel">
            <h2>Recent on OneSignal</h2>
            @forelse($recentRemote as $n)
                <div style="padding:0.55rem 0;border-bottom:1px solid var(--line)">
                    <strong>{{ data_get($n, 'headings.en') ?: data_get($n, 'email_subject') ?: 'Untitled' }}</strong>
                    <div class="muted" style="font-size:0.8rem;margin-top:0.2rem">
                        {{ data_get($n, 'successful', 0) }} delivered
                        · {{ \Illuminate\Support\Carbon::createFromTimestamp((int) data_get($n, 'queued_at', time()))->diffForHumans() }}
                    </div>
                </div>
            @empty
                <p class="muted" style="margin:0">No remote notifications returned.</p>
            @endforelse
        </div>
    </div>
@endsection

@push('styles')
<style>
    .overview-heading {
        font-family: var(--display);
        font-size: 1.35rem;
        font-weight: 600;
        letter-spacing: -0.03em;
        margin: 0 0 0.35rem;
    }
    .visually-hidden {
        position: absolute;
        width: 1px;
        height: 1px;
        padding: 0;
        margin: -1px;
        overflow: hidden;
        clip: rect(0, 0, 0, 0);
        white-space: nowrap;
        border: 0;
    }
    .composer-hero {
        background: var(--panel);
        border: 1px solid var(--line);
        border-radius: 24px;
        padding: 2.4rem 2rem 1.6rem;
        margin: 0 0 2.25rem;
        box-shadow: var(--shadow);
        text-align: center;
    }
    .composer-kicker {
        margin: 0 0 0.55rem;
        font-size: 0.78rem;
        font-weight: 500;
        letter-spacing: 0.02em;
        color: var(--muted);
    }
    .composer-hero h1 {
        margin-bottom: 0.45rem;
        font-size: clamp(2.15rem, 5vw, 3.15rem);
    }
    .composer-lede {
        margin: 0 auto 0.15rem;
        max-width: 36rem;
        font-size: 1.08rem;
    }
    .composer-form { margin-top: 1.35rem; }
    .composer-bar {
        display: flex;
        gap: 0.4rem;
        align-items: center;
        max-width: 40rem;
        margin: 0 auto;
        padding: 0.4rem 0.4rem 0.4rem 0.2rem;
        background: #f5f5f7;
        border: 1px solid rgba(0, 0, 0, 0.06);
        border-radius: 18px;
        transition: border-color 0.15s ease, box-shadow 0.15s ease, background-color 0.15s ease;
    }
    .composer-bar:focus-within {
        background: #fff;
        border-color: var(--accent);
        box-shadow: 0 0 0 4px rgba(0, 113, 227, 0.16);
    }
    .composer-bar input {
        flex: 1;
        width: auto;
        min-width: 0;
        border: 0;
        background: transparent;
        border-radius: 14px;
        padding: 0.7rem 1rem;
        font: inherit;
        font-size: 1.05rem;
        color: var(--ink);
        box-shadow: none;
    }
    .composer-bar input::placeholder { color: #86868b; }
    .composer-bar input:focus {
        outline: none;
        border-color: transparent;
        box-shadow: none;
    }
    .composer-bar .btn {
        padding: 0.7rem 1.15rem;
        flex-shrink: 0;
        font-size: 0.95rem;
    }
    .composer-suggestions {
        display: flex;
        flex-wrap: wrap;
        justify-content: center;
        gap: 0.45rem;
        margin-top: 1rem;
    }
    .composer-suggestions button {
        border: 1px solid var(--line);
        background: #fff;
        color: var(--ink);
        border-radius: 999px;
        padding: 0.42rem 0.85rem;
        font: inherit;
        font-size: 0.82rem;
        font-weight: 500;
        cursor: pointer;
        transition: background-color 0.15s ease, border-color 0.15s ease, color 0.15s ease;
    }
    .composer-suggestions button:hover {
        background: #f5f5f7;
        color: var(--accent);
        border-color: rgba(0, 113, 227, 0.28);
    }
    .composer-thread {
        margin: 1.35rem auto 0;
        max-width: 40rem;
        display: flex;
        flex-direction: column;
        gap: 0.7rem;
        text-align: left;
    }
    .composer-bubble {
        border: 0;
        border-radius: 20px;
        padding: 0.85rem 1.05rem;
        background: #e9e9eb;
        max-width: 92%;
        align-self: flex-start;
    }
    .composer-bubble.user {
        background: var(--accent);
        color: #fff;
        align-self: flex-end;
        border-radius: 20px 20px 6px 20px;
    }
    .composer-bubble.assistant {
        border-radius: 20px 20px 20px 6px;
    }
    .composer-bubble.err {
        background: var(--danger-soft);
        color: #c41e16;
        align-self: stretch;
        max-width: 100%;
    }
    .composer-role {
        font-size: 0.72rem;
        font-weight: 500;
        letter-spacing: 0;
        text-transform: none;
        color: var(--muted);
        margin: 0 0 0.3rem;
    }
    .composer-bubble.user .composer-role {
        display: none;
    }
    .composer-bubble p { margin: 0; white-space: pre-wrap; }
    .composer-steps {
        margin: 0.65rem 0 0;
        padding-left: 1.15rem;
    }
    .composer-steps li { margin: 0.25rem 0; }
    .composer-draft {
        margin-top: 0.8rem;
        background: #fff;
        border: 1px solid var(--line);
        border-radius: 14px;
        padding: 0.95rem 1rem;
        text-align: left;
    }
    .composer-draft h3 {
        font-size: 0.78rem;
        font-weight: 500;
        letter-spacing: -0.01em;
        color: var(--muted);
        margin: 0 0 0.4rem;
        text-transform: none;
    }
    .composer-draft .draft-title {
        font-family: var(--display);
        font-size: 1.2rem;
        font-weight: 600;
        letter-spacing: -0.03em;
        margin: 0 0 0.35rem;
    }
    .composer-draft .draft-body {
        margin: 0 0 0.8rem;
        white-space: pre-wrap;
        color: var(--ink);
    }
    .composer-filters {
        margin: 0 0 0.75rem;
        padding-left: 1.15rem;
        color: var(--ink);
    }
    .composer-filters li { margin: 0.2rem 0; }
    .composer-thinking { color: var(--muted); font-style: italic; }
    .composer-hero .hint { text-align: center; }
    .composer-reply {
        display: flex;
        gap: 0.35rem;
        align-items: center;
        align-self: stretch;
        max-width: 100%;
        margin-top: -0.2rem;
        padding: 0.32rem 0.32rem 0.32rem 0.2rem;
        background: #f5f5f7;
        border: 1px solid rgba(0, 0, 0, 0.06);
        border-radius: 16px;
    }
    .composer-reply:focus-within {
        background: #fff;
        border-color: var(--accent);
        box-shadow: 0 0 0 4px rgba(0, 113, 227, 0.16);
    }
    .composer-reply input {
        flex: 1;
        width: auto;
        min-width: 0;
        border: 0;
        background: transparent;
        border-radius: 12px;
        padding: 0.55rem 0.85rem;
        font: inherit;
        font-size: 0.95rem;
        color: var(--ink);
        box-shadow: none;
    }
    .composer-reply input::placeholder { color: #86868b; }
    .composer-reply input:focus {
        outline: none;
        border-color: transparent;
        box-shadow: none;
    }
    .composer-reply .btn {
        padding: 0.55rem 0.95rem;
        flex-shrink: 0;
        font-size: 0.9rem;
    }
    @media (max-width: 640px) {
        .composer-hero { padding: 1.6rem 1.1rem 1.2rem; }
        .composer-bar { flex-direction: column; padding: 0.45rem; }
        .composer-bar .btn { justify-content: center; width: 100%; }
        .composer-reply { flex-direction: column; padding: 0.4rem; }
        .composer-reply .btn { justify-content: center; width: 100%; }
    }
</style>
@endpush

@push('scripts')
<script>
(() => {
    const root = document.getElementById('composer-assistant');
    if (!root || root.dataset.configured !== '1') return;

    const form = document.getElementById('composer-form');
    const input = document.getElementById('composer-input');
    const submit = document.getElementById('composer-submit');
    const thread = document.getElementById('composer-thread');
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content
        || form.querySelector('input[name="_token"]')?.value;
    const history = [];

    const escapeHtml = (value) => String(value)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');

    const appendBubble = (html) => {
        thread.hidden = false;
        thread.insertAdjacentHTML('beforeend', html);
        thread.lastElementChild?.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    };

    const replyForms = () => [...thread.querySelectorAll('.composer-reply')];

    const setBusy = (busy) => {
        submit.disabled = busy;
        input.disabled = busy;
        submit.textContent = busy ? 'Thinking…' : 'Ask';
        replyForms().forEach((form) => {
            const replyInput = form.querySelector('input');
            const replySubmit = form.querySelector('button');
            if (replyInput) replyInput.disabled = busy;
            if (replySubmit) {
                replySubmit.disabled = busy;
                replySubmit.textContent = busy ? 'Thinking…' : 'Reply';
            }
        });
    };

    const focusLatestReply = () => {
        const latest = replyForms().at(-1)?.querySelector('input');
        if (latest) {
            latest.focus();
            return;
        }
        input.focus();
    };

    const appendReplyBox = () => {
        appendBubble(`
            <form class="composer-reply" autocomplete="off">
                <label class="visually-hidden">Reply to the composer</label>
                <input type="text" maxlength="4000" placeholder="Reply to continue this conversation…">
                <button class="btn primary" type="submit">Reply</button>
            </form>
        `);
    };

    const draftFields = (draft, channel) => {
        const keys = (draft.segment_keys || []).map((key) =>
            `<input type="hidden" name="segment_keys[]" value="${escapeHtml(key)}">`
        ).join('');
        const tags = (draft.tag_filters || []).map((row, index) => `
            <input type="hidden" name="tag_filters[${index}][key]" value="${escapeHtml(row.key || '')}">
            <input type="hidden" name="tag_filters[${index}][value]" value="${escapeHtml(row.value || '')}">
        `).join('');
        const filters = (draft.filters || []).map((row, index) => `
            <input type="hidden" name="filters[${index}][parameter]" value="${escapeHtml(row.parameter || '')}">
            <input type="hidden" name="filters[${index}][relation]" value="${escapeHtml(row.relation || '=')}">
            <input type="hidden" name="filters[${index}][value]" value="${escapeHtml(row.value || '')}">
            <input type="hidden" name="filters[${index}][operator]" value="${escapeHtml(row.operator || 'AND')}">
            <input type="hidden" name="filters[${index}][tag_key]" value="${escapeHtml(row.tag_key || '')}">
        `).join('');
        const title = channel === 'email' ? (draft.subject || draft.heading || '') : (draft.heading || draft.subject || '');
        return `
            <input type="hidden" name="channel" value="${escapeHtml(channel)}">
            <input type="hidden" name="name" value="${escapeHtml(draft.name || title)}">
            <input type="hidden" name="heading" value="${escapeHtml(draft.heading || title)}">
            <input type="hidden" name="subject" value="${escapeHtml(draft.subject || title)}">
            <input type="hidden" name="body" value="${escapeHtml(draft.body || '')}">
            <input type="hidden" name="url" value="${escapeHtml(draft.url || '')}">
            <input type="hidden" name="image_url" value="${escapeHtml(draft.image_url || '')}">
            <input type="hidden" name="from_name" value="${escapeHtml(draft.from_name || 'BrickSearch')}">
            <input type="hidden" name="target_mode" value="${escapeHtml(draft.target_mode || 'segments')}">
            <input type="hidden" name="individual_lookup" value="${escapeHtml(draft.individual_lookup || '')}">
            <input type="hidden" name="individual_user_id" value="${escapeHtml(draft.individual_user_id || '')}">
            ${keys}
            ${tags}
            ${filters}
        `;
    };

    const membersUrl = (segment) => {
        const params = new URLSearchParams();
        (segment.segment_keys || []).forEach((key) => {
            if (key) params.append('segment_keys[]', key);
        });
        (segment.tag_filters || []).forEach((row, index) => {
            if (!row || !row.key || !row.value) return;
            params.append(`tag_filters[${index}][key]`, row.key);
            params.append(`tag_filters[${index}][value]`, row.value);
        });
        const query = params.toString();
        return query ? `${root.dataset.membersUrl}?${query}` : root.dataset.membersUrl;
    };

    const segmentFields = (segment) => {
        const keys = (segment.segment_keys || []).map((key) =>
            `<input type="hidden" name="segment_keys[]" value="${escapeHtml(key)}">`
        ).join('');
        const tags = (segment.tag_filters || []).map((row, index) => `
            <input type="hidden" name="tag_filters[${index}][key]" value="${escapeHtml(row.key || '')}">
            <input type="hidden" name="tag_filters[${index}][value]" value="${escapeHtml(row.value || '')}">
        `).join('');
        const filters = (segment.filters || []).map((row, index) => `
            <input type="hidden" name="filters[${index}][parameter]" value="${escapeHtml(row.parameter || '')}">
            <input type="hidden" name="filters[${index}][relation]" value="${escapeHtml(row.relation || '=')}">
            <input type="hidden" name="filters[${index}][value]" value="${escapeHtml(row.value || '')}">
            <input type="hidden" name="filters[${index}][operator]" value="${escapeHtml(row.operator || 'AND')}">
            <input type="hidden" name="filters[${index}][tag_key]" value="${escapeHtml(row.tag_key || '')}">
        `).join('');
        return `
            <input type="hidden" name="source" value="${escapeHtml(segment.source || 'local')}">
            <input type="hidden" name="name" value="${escapeHtml(segment.name || '')}">
            <input type="hidden" name="description" value="${escapeHtml(segment.description || '')}">
            ${keys}
            ${tags}
            ${filters}
        `;
    };

    const renderAssistant = (data) => {
        const steps = Array.isArray(data.steps) && data.steps.length
            ? `<ol class="composer-steps">${data.steps.map((step) => `<li>${escapeHtml(step)}</li>`).join('')}</ol>`
            : '';
        let draftHtml = '';
        if (data.mode === 'draft' && data.draft) {
            const channel = data.channel || 'push';
            const title = channel === 'email'
                ? (data.draft.subject || data.draft.heading || 'Untitled email')
                : (data.draft.heading || data.draft.subject || 'Untitled push');
            const filterLines = Array.isArray(data.draft.filter_summary) && data.draft.filter_summary.length
                ? `<ol class="composer-filters">${data.draft.filter_summary.map((line) => `<li>${escapeHtml(line)}</li>`).join('')}</ol>`
                : '';
            const planned = Array.isArray(data.draft.planned_segments) && data.draft.planned_segments.length
                ? `<p class="hint" style="margin:0 0 0.75rem">${data.draft.planned_segments.map((name) => escapeHtml(name)).join(', ')}</p>`
                : '';
            const openLabel = 'Open in compose';
            draftHtml = `
                <div class="composer-draft">
                    <h3>Draft ${escapeHtml(channel)} · ${escapeHtml(data.audience_label || 'All')}</h3>
                    <p class="draft-title">${escapeHtml(title)}</p>
                    <p class="draft-body">${escapeHtml(data.draft.body || '')}</p>
                    ${data.draft.image_url ? `<p class="hint" style="margin:0 0 0.75rem">Image: ${escapeHtml(data.draft.image_url)}</p>` : ''}
                    ${filterLines}
                    ${planned}
                    <form method="post" action="${escapeHtml(root.dataset.openUrl)}">
                        <input type="hidden" name="_token" value="${escapeHtml(csrf)}">
                        ${draftFields(data.draft, channel)}
                        <button class="btn ${channel}" type="submit">${openLabel}</button>
                    </form>
                </div>
            `;
        }
        if (data.mode === 'segment' && data.segment) {
            const local = (data.segment.source || 'local') !== 'onesignal';
            const filters = Array.isArray(data.segment.filter_summary) && data.segment.filter_summary.length
                ? `<ol class="composer-filters">${data.segment.filter_summary.map((line) => `<li>${escapeHtml(line)}</li>`).join('')}</ol>`
                : '';
            const count = data.segment.match_count != null
                ? `<p class="hint" style="margin:0 0 0.75rem">${Number(data.segment.match_count).toLocaleString()} matching app users in the local database</p>`
                : '';
            const members = local
                ? `<a class="btn" href="${escapeHtml(membersUrl(data.segment))}">View matching users</a>`
                : '';
            const actions = local ? `
                <div style="display:flex;flex-wrap:wrap;gap:0.45rem">
                    ${members}
                    <form method="post" action="${escapeHtml(root.dataset.segmentUrl)}">
                        <input type="hidden" name="_token" value="${escapeHtml(csrf)}">
                        <input type="hidden" name="save_only" value="1">
                        ${segmentFields(data.segment)}
                        <button class="btn primary" type="submit">Save audience</button>
                    </form>
                    <form method="post" action="${escapeHtml(root.dataset.segmentUrl)}">
                        <input type="hidden" name="_token" value="${escapeHtml(csrf)}">
                        <input type="hidden" name="channel" value="email">
                        ${segmentFields(data.segment)}
                        <button class="btn email" type="submit">Save &amp; email with Resend</button>
                    </form>
                    <form method="post" action="${escapeHtml(root.dataset.segmentUrl)}">
                        <input type="hidden" name="_token" value="${escapeHtml(csrf)}">
                        <input type="hidden" name="channel" value="push">
                        ${segmentFields(data.segment)}
                        <button class="btn push" type="submit">Save &amp; open push</button>
                    </form>
                </div>
            ` : `
                <form method="post" action="${escapeHtml(root.dataset.segmentUrl)}">
                    <input type="hidden" name="_token" value="${escapeHtml(csrf)}">
                    ${segmentFields(data.segment)}
                    <button class="btn primary" type="submit">Create OneSignal segment</button>
                </form>
            `;
            draftHtml = `
                <div class="composer-draft">
                    <h3>${local ? 'Twosignal audience (database / Resend)' : 'OneSignal segment (push only)'}</h3>
                    <p class="draft-title">${escapeHtml(data.segment.name || 'Untitled audience')}</p>
                    ${data.segment.description ? `<p class="draft-body">${escapeHtml(data.segment.description)}</p>` : ''}
                    ${filters}
                    ${count}
                    ${actions}
                </div>
            `;
        }
        appendBubble(`
            <div class="composer-bubble assistant">
                <p class="composer-role">Composer</p>
                <p>${escapeHtml(data.reply || '')}</p>
                ${steps}
                ${draftHtml}
            </div>
        `);
        const summary = [
            data.reply,
            data.mode === 'draft' ? `Draft ${data.channel}: ${data.draft?.heading || data.draft?.subject || ''}` : '',
            data.mode === 'segment' ? `Segment: ${data.segment?.name || ''} · ${(data.segment?.filter_summary || []).join('; ')}` : '',
        ].filter(Boolean).join('\n');
        history.push({ role: 'assistant', content: summary });
        appendReplyBox();
    };

    const composerFailure = async (response) => {
        const payload = await response.json().catch(() => ({}));
        if (response.status === 401) {
            throw new Error('Your session expired. Refresh the page and sign in again.');
        }
        if (response.status === 419) {
            throw new Error('The page timed out. Refresh and try again.');
        }
        const detail = payload.error || payload.message || '';
        if (detail !== '') {
            throw new Error(typeof detail === 'string' ? detail : `Could not reach the composer (${response.status}).`);
        }
        if (response.status === 502 || response.status === 504) {
            throw new Error('The composer request timed out before Claude replied. Try again — if it keeps happening, the server proxy is cutting the request off.');
        }
        throw new Error(`Could not reach the composer (${response.status}).`);
    };

    const readComposerResponse = async (response, thinking) => {
        const type = response.headers.get('content-type') || '';
        if (!type.includes('text/event-stream') || !response.body) {
            if (!response.ok) {
                await composerFailure(response);
            }
            return response.json();
        }

        const reader = response.body.getReader();
        const decoder = new TextDecoder();
        let buf = '';
        let result = null;

        const handleBlock = (block) => {
            let event = 'message';
            const data = [];
            for (const line of block.split(/\r?\n/)) {
                if (line.startsWith(':')) continue;
                if (line.startsWith('event:')) event = line.slice(6).trim();
                else if (line.startsWith('data:')) data.push(line.slice(5).trim());
            }
            if (data.length === 0 || event === 'ping') {
                const note = thinking?.querySelector('.composer-thinking');
                if (note && event === 'ping') note.textContent = 'Still writing…';
                return;
            }
            const parsed = JSON.parse(data.join('\n'));
            if (event === 'error') {
                throw new Error(parsed.error || 'The composer failed. Try again in a moment.');
            }
            if (event === 'result') result = parsed;
        };

        while (true) {
            const { value, done } = await reader.read();
            if (done) break;
            buf += decoder.decode(value, { stream: true });
            let split;
            while ((split = buf.indexOf('\n\n')) !== -1) {
                handleBlock(buf.slice(0, split));
                buf = buf.slice(split + 2);
            }
        }
        if (buf.trim() !== '') handleBlock(buf);
        if (!response.ok && !result) {
            throw new Error('The composer request timed out before Claude replied. Try again — if it keeps happening, the server proxy is cutting the request off.');
        }
        if (!result) {
            throw new Error('The composer closed the connection before Claude replied.');
        }
        return result;
    };

    const ask = async (message) => {
        const text = (message || '').trim();
        if (!text) return;

        appendBubble(`
            <div class="composer-bubble user">
                <p class="composer-role">You</p>
                <p>${escapeHtml(text)}</p>
            </div>
        `);
        appendBubble(`<div class="composer-bubble assistant composer-thinking-row"><p class="composer-thinking">Writing a reply…</p></div>`);
        const thinking = thread.querySelector('.composer-thinking-row:last-of-type');
        setBusy(true);

        try {
            const response = await fetch(root.dataset.askUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrf,
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-Composer-Stream': '1',
                },
                body: JSON.stringify({ message: text, history }),
            });
            const payload = await readComposerResponse(response, thinking);
            thinking?.remove();
            history.push({ role: 'user', content: text });
            renderAssistant(payload);
        } catch (error) {
            thinking?.remove();
            appendBubble(`
                <div class="composer-bubble err">
                    <p class="composer-role">Error</p>
                    <p>${escapeHtml(error.message || 'Something went wrong.')}</p>
                </div>
            `);
        } finally {
            setBusy(false);
            input.value = '';
            focusLatestReply();
        }
    };

    form.addEventListener('submit', (event) => {
        event.preventDefault();
        ask(input.value);
    });

    thread.addEventListener('submit', (event) => {
        const reply = event.target.closest('.composer-reply');
        if (!reply) return;
        event.preventDefault();
        const replyInput = reply.querySelector('input');
        const text = replyInput?.value || '';
        if (replyInput) replyInput.value = '';
        ask(text);
    });

    document.getElementById('composer-suggestions')?.addEventListener('click', (event) => {
        const button = event.target.closest('button[data-prompt]');
        if (!button) return;
        ask(button.dataset.prompt);
    });
})();
</script>
@endpush

