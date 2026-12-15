@extends('layouts.app')

@section('title', 'Compose push')

@section('content')
    @php
        $fromTemplate = $fromTemplate ?? null;
        $pushTemplates = $pushTemplates ?? collect();
        $customizeMessage = $customizeMessage ?? true;
        $templateHeading = old('heading', $fromTemplate?->heading ?? '');
        $templateBody = old('body', $fromTemplate?->body ?? '');
        $templateImageUrl = old('image_url', $fromTemplate?->image_url ?? '');
        $templateUrl = old('url', $fromTemplate?->url ?? '');
    @endphp
    <h1>Compose push</h1>
    <p class="lede">Build an audience, tap tags into the message (they show as chips, not Liquid), and preview before send.</p>

    @if($errors->any())
        <div class="errors">
            <ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif

    <form method="post" action="{{ route('push.confirm') }}" class="panel">
        @csrf
        @include('partials.audience-builder')
        @include('partials.personalization')

        @if($pushTemplates->isNotEmpty())
            <div class="field">
                <label for="load_template">Start from template</label>
                <select id="load_template" onchange="if (this.value) { const u = new URL(@json(route('push.create')), window.location.origin); u.searchParams.set('template', this.value); ['audience','segment'].forEach(k => { const v = new URLSearchParams(window.location.search).get(k); if (v) u.searchParams.set(k, v); }); window.location = u.toString(); }">
                    <option value="">Blank push</option>
                    @foreach($pushTemplates as $tpl)
                        <option value="{{ $tpl->id }}" @selected((int) ($fromTemplate?->id) === (int) $tpl->id)>{{ $tpl->name }}</option>
                    @endforeach
                </select>
            </div>
        @endif

        <div class="field">
            <label for="name">Internal name (optional)</label>
            <input id="name" type="text" name="name" value="{{ old('name', $fromTemplate?->name) }}">
        </div>

        @if($fromTemplate && ! $customizeMessage)
            <div class="flash ok" style="margin-bottom:1rem">
                <strong>Template:</strong> {{ $fromTemplate->name }}
                <div class="muted" style="margin-top:0.35rem;font-size:0.9rem">
                    @if($templateHeading)
                        <div><strong>Title</strong> {{ $templateHeading }}</div>
                    @else
                        <div class="hint" style="margin-top:0.25rem">No title saved on this template.</div>
                    @endif
                    @if($templateBody)
                        <div style="margin-top:0.25rem"><strong>Message</strong> {{ \Illuminate\Support\Str::limit($templateBody, 200) }}</div>
                    @else
                        <div class="hint" style="margin-top:0.25rem">No message body saved — use <strong>Customize copy</strong> to add one before send.</div>
                    @endif
                </div>
                <p style="margin:0.75rem 0 0">
                    <a class="btn" href="{{ route('push.create', array_filter(['template' => $fromTemplate->id, 'customize' => 1, 'audience' => request('audience'), 'segment' => request('segment')])) }}">Customize copy</a>
                    <a class="btn" href="{{ route('templates.edit', $fromTemplate) }}">Amend template</a>
                </p>
            </div>
            <input type="hidden" id="heading" name="heading" value="{{ $templateHeading }}">
            <input type="hidden" id="body" name="body" value="{{ $templateBody }}">
            <input type="hidden" id="image_url" name="image_url" value="{{ $templateImageUrl }}">
            <input type="hidden" id="url" name="url" value="{{ $templateUrl }}">
        @else
            <div class="field">
                <label for="heading">Title</label>
                @include('partials.chip-field', [
                    'fieldId' => 'heading',
                    'fieldName' => 'heading',
                    'value' => $templateHeading,
                    'required' => true,
                    'multiline' => false,
                    'placeholder' => 'Type text, tap tags below…',
                    'dynamicValues' => $dynamicValues,
                ])
            </div>
            <div class="field">
                <label for="body">Message</label>
                @include('partials.chip-field', [
                    'fieldId' => 'body',
                    'fieldName' => 'body',
                    'value' => $templateBody,
                    'required' => true,
                    'multiline' => true,
                    'placeholder' => 'Type your message, tap tags to insert…',
                    'dynamicValues' => $dynamicValues,
                ])
            </div>

            <div class="field">
                <label for="image_url">Image (optional)</label>
                <input
                    id="image_url"
                    type="url"
                    name="image_url"
                    value="{{ $templateImageUrl }}"
                    placeholder="https://…/image.jpg"
                    autocomplete="off"
                >
                <button type="button" class="btn" data-media-target="image_url" style="margin-top:0.4rem">Choose from library</button>
                <p class="hint" style="margin:0.35rem 0 0">
                    Public https JPG, PNG, or GIF. Shown expanded on iOS and Android (and Chrome web).
                    Landscape around 2:1 works best — OneSignal recommends at least 512×256.
                </p>
                <div id="push-image-preview" class="push-image-preview" @style(['display:none' => ! $templateImageUrl])>
                    <img id="push-image-preview-img" src="{{ $templateImageUrl }}" alt="Push image preview">
                </div>
            </div>
        @endif

        @include('partials.message-preview')

        @if($customizeMessage)
            <div class="field">
                <label for="url">Launch URL (optional)</label>
                <input id="url" type="url" name="url" value="{{ $templateUrl }}">
            </div>
        @endif

        <div class="field">
            <label for="send_after">Schedule (optional)</label>
            <input id="send_after" type="datetime-local" name="send_after" value="{{ old('send_after') }}">
        </div>
        <div class="field">
            <label><input type="checkbox" name="save_as_template" value="1" @checked(old('save_as_template'))> Save as template</label>
        </div>
        <div class="field">
            <label for="template_name">Template name</label>
            <input id="template_name" type="text" name="template_name" value="{{ old('template_name') }}">
        </div>
        <button class="btn primary" type="submit">Review &amp; publish</button>
    </form>
@endsection

@push('scripts')
<style>
    .push-image-preview {
        margin-top: 0.75rem;
        max-width: 26rem;
        border: 1px solid var(--line);
        border-radius: 12px;
        overflow: hidden;
        background: #111;
    }
    .push-image-preview img {
        display: block;
        width: 100%;
        height: auto;
        max-height: 14rem;
        object-fit: cover;
    }
</style>
<script>
(() => {
    const input = document.getElementById('image_url');
    const wrap = document.getElementById('push-image-preview');
    const img = document.getElementById('push-image-preview-img');
    if (!input || !wrap || !img) return;

    const refresh = () => {
        const url = (input.value || '').trim();
        if (/^https:\/\//i.test(url)) {
            img.src = url;
            wrap.style.display = '';
        } else {
            wrap.style.display = 'none';
            img.removeAttribute('src');
        }
    };

    input.addEventListener('input', refresh);
    img.addEventListener('error', () => { wrap.style.display = 'none'; });
    refresh();
})();
</script>
@include('partials.media-picker')
@endpush
