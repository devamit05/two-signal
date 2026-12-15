@extends('layouts.app')

@section('title', 'Media library')

@section('content')
    <h1>Media library</h1>
    <p class="lede">Upload images once and reuse them in emails and push notifications. Pick them from the <strong>Add image</strong> dialog in the email composer, or the push image field.</p>

    @if($errors->any())
        <div class="errors">
            <ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif

    <form method="post" action="{{ route('media.store') }}" enctype="multipart/form-data" class="panel">
        @csrf
        <div class="field" style="max-width:32rem">
            <label for="media-files">Upload images</label>
            <input id="media-files" type="file" name="files[]" multiple required accept="image/jpeg,image/png,image/gif,image/webp">
            <p class="hint" style="margin:0.35rem 0 0">
                {{ strtoupper(implode(', ', $mimes)) }} · up to {{ number_format($maxKb / 1024, 1) }} MB each · 20 files at a time.
                Images are public once uploaded, so only add things you are happy to send.
            </p>
        </div>
        <button class="btn primary" type="submit">Upload</button>
    </form>

    <div class="panel">
        <form method="get" action="{{ route('media.index') }}" class="actions" style="margin:0 0 1rem">
            <input type="search" name="q" value="{{ $q }}" placeholder="Search by name…" style="max-width:20rem">
            <button class="btn" type="submit">Search</button>
            @if($q !== '')
                <a class="btn" href="{{ route('media.index') }}">Clear</a>
            @endif
        </form>

        @if($assets->isEmpty())
            <p class="muted" style="margin:0">{{ $q !== '' ? 'No images match that search.' : 'No images yet. Upload some above.' }}</p>
        @else
            <div class="media-grid">
                @foreach($assets as $asset)
                    <div class="media-card">
                        <a class="media-thumb" href="{{ $asset->url() }}" target="_blank" rel="noopener">
                            <img src="{{ $asset->url() }}" alt="{{ $asset->alt ?: $asset->name }}" loading="lazy">
                        </a>
                        <div class="media-meta">
                            <form method="post" action="{{ route('media.update', $asset) }}">
                                @csrf
                                @method('PUT')
                                <input type="text" name="name" value="{{ $asset->name }}" required maxlength="200" aria-label="Name">
                                <input type="text" name="alt" value="{{ $asset->alt }}" maxlength="255" placeholder="Alt text" aria-label="Alt text">
                                <button class="btn" type="submit">Save</button>
                            </form>
                            <p class="hint" style="margin:0.4rem 0">
                                @if($asset->width && $asset->height){{ $asset->width }}×{{ $asset->height }} · @endif{{ number_format($asset->size / 1024) }} KB
                            </p>
                            <div class="actions" style="margin:0">
                                <button class="btn media-copy" type="button" data-url="{{ $asset->url() }}">Copy URL</button>
                                <form method="post" action="{{ route('media.destroy', $asset) }}" onsubmit="return confirm('Delete this image? Emails already sent, and any templates using it, will show a broken image.')">
                                    @csrf
                                    @method('DELETE')
                                    <button class="btn danger" type="submit">Delete</button>
                                </form>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
            <div style="margin-top:1rem">{{ $assets->links() }}</div>
        @endif
    </div>

    <style>
        .media-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(15rem, 1fr));
            gap: 1rem;
        }
        .media-card {
            border: 1px solid var(--line);
            border-radius: 10px;
            background: #fff;
            overflow: hidden;
        }
        .media-thumb {
            display: block;
            aspect-ratio: 4 / 3;
            background: var(--bg-2);
        }
        .media-thumb img {
            display: block;
            width: 100%;
            height: 100%;
            object-fit: contain;
        }
        .media-meta { padding: 0.75rem; }
        .media-meta form input[type="text"] { margin-bottom: 0.4rem; }
    </style>
    <script>
        document.querySelectorAll('.media-copy').forEach(btn => {
            btn.addEventListener('click', async () => {
                try {
                    await navigator.clipboard.writeText(btn.dataset.url);
                    const label = btn.textContent;
                    btn.textContent = 'Copied';
                    setTimeout(() => { btn.textContent = label; }, 1200);
                } catch (_) {
                    window.prompt('Copy this URL', btn.dataset.url);
                }
            });
        });
    </script>
@endsection
