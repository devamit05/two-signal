@php
    $value = old('youtube_url', $value ?? '');
    $parsed = \App\Support\YouTubeVideo::parse($value);
@endphp

<div class="field" id="youtube-embed-field">
    <label for="youtube_url">YouTube video (optional)</label>
    <input
        id="youtube_url"
        type="url"
        name="youtube_url"
        value="{{ $value }}"
        placeholder="https://www.youtube.com/watch?v=…"
        autocomplete="off"
    >
    <p class="hint">
        Adds a tap-to-play thumbnail in the Resend HTML template.
        Email clients cannot play an iframe, so recipients open YouTube from the image.
        You can also paste a YouTube link in the body.
    </p>
    <div id="youtube-embed-preview" class="youtube-embed-preview" @if(!$parsed) hidden @endif>
        @if($parsed)
            <a href="{{ $parsed->watchUrl() }}" target="_blank" rel="noopener">
                <img src="{{ $parsed->thumbnailUrl() }}" alt="YouTube thumbnail">
            </a>
            <div class="hint" style="margin-top:0.45rem">▶ Watch on YouTube</div>
        @endif
    </div>
</div>

<style>
    .youtube-embed-preview {
        margin-top: 0.7rem;
        max-width: 28rem;
        border: 1px solid var(--line);
        border-radius: 8px;
        overflow: hidden;
        background: #111;
    }
    .youtube-embed-preview img {
        display: block;
        width: 100%;
        height: auto;
    }
    .youtube-embed-preview .hint {
        padding: 0 0.75rem 0.7rem;
        color: #d8efe6;
    }
</style>
<script>
(() => {
    const input = document.getElementById('youtube_url');
    const preview = document.getElementById('youtube-embed-preview');
    if (!input || !preview) return;

    function parseId(raw) {
        const value = (raw || '').trim();
        if (!value) return null;
        if (/^[a-zA-Z0-9_-]{11}$/.test(value)) return value;
        try {
            const url = new URL(value.match(/^https?:\/\//i) ? value : 'https://' + value);
            const host = url.hostname.replace(/^www\./, '');
            if (host === 'youtu.be') {
                const id = url.pathname.replace(/^\/+/, '').split('/')[0];
                return /^[a-zA-Z0-9_-]{11}$/.test(id) ? id : null;
            }
            if (host.includes('youtube.com') || host.includes('youtube-nocookie.com')) {
                const v = url.searchParams.get('v');
                if (v && /^[a-zA-Z0-9_-]{11}$/.test(v)) return v;
                const match = url.pathname.match(/\/(embed|shorts|live|v)\/([a-zA-Z0-9_-]{11})/);
                return match ? match[2] : null;
            }
        } catch (_) {
            return null;
        }
        return null;
    }

    function render() {
        const id = parseId(input.value);
        if (!id) {
            preview.hidden = true;
            preview.innerHTML = '';
            return;
        }
        preview.hidden = false;
        preview.innerHTML = `
            <a href="https://www.youtube.com/watch?v=${id}" target="_blank" rel="noopener">
                <img src="https://img.youtube.com/vi/${id}/hqdefault.jpg" alt="YouTube thumbnail">
            </a>
            <div class="hint" style="margin-top:0.45rem">▶ Watch on YouTube</div>
        `;
    }

    input.addEventListener('input', render);
    input.addEventListener('change', render);
})();
</script>
