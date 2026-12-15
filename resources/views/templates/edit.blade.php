@extends('layouts.app')

@section('title', 'Amend template')

@section('content')
    <h1>Amend template</h1>
    <p class="lede">{{ $template->name }}</p>

    @if($errors->any())
        <div class="errors">
            <ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif

    <form method="post" action="{{ route('templates.update', $template) }}" class="panel">
        @csrf
        @method('PUT')

        <div class="field">
            <label for="name">Name</label>
            <input id="name" type="text" name="name" value="{{ old('name', $template->name) }}" required maxlength="255">
        </div>
        <div class="field">
            <label for="channel">Channel</label>
            <select id="channel" name="channel" required>
                <option value="email" @selected(old('channel', $template->channel) === 'email')>Email</option>
                <option value="push" @selected(old('channel', $template->channel) === 'push')>Push</option>
            </select>
        </div>
        <div class="field">
            <label for="subject">Subject</label>
            <input id="subject" type="text" name="subject" value="{{ old('subject', \App\Support\StatementHtml::subject($template->subject, $template->body, $template->name, $template->heading ?? '')) }}" maxlength="255">
        </div>
        <div class="field">
            <label for="heading">Heading</label>
            <input id="heading" type="text" name="heading" value="{{ old('heading', $template->heading) }}" maxlength="255">
        </div>
        <div class="field">
            <label for="body">Body</label>
            <textarea id="body" name="body" rows="16" required>{{ old('body', $template->body) }}</textarea>
        </div>
        <div class="field">
            <label for="image_url">Image URL</label>
            <input id="image_url" type="text" name="image_url" value="{{ old('image_url', $template->image_url) }}" maxlength="2048">
            <button type="button" class="btn" data-media-target="image_url" style="margin-top:0.4rem">Choose from library</button>
        </div>
        <div class="field">
            <label for="url">Link URL</label>
            <input id="url" type="text" name="url" value="{{ old('url', $template->url) }}" maxlength="2048">
        </div>
        <div class="field">
            <label for="youtube_url">YouTube URL</label>
            <input id="youtube_url" type="text" name="youtube_url" value="{{ old('youtube_url', $template->youtube_url) }}" maxlength="2048">
        </div>

        <div class="actions">
            <button class="btn primary" type="submit">Save</button>
            <a class="btn" href="#message-preview-panel">Preview</a>
            <a class="btn" href="{{ route('templates.index') }}">Cancel</a>
        </div>
    </form>

    @include('partials.media-picker')
    @include('partials.message-preview', [
        'channel' => old('channel', $template->channel) === 'push' ? 'push' : 'email',
        'previewUsers' => collect(),
    ])
@endsection
