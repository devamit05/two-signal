@extends('layouts.app')

@section('title', 'Compose email')

@section('content')
    @php
        $fromTemplate = $fromTemplate ?? null;
        $emailTemplates = $emailTemplates ?? collect();
    @endphp
    <h1>Compose email</h1>
    <p class="lede">Build a local Twosignal audience from <code>app_users</code>, tap tags into the message, optionally embed a YouTube video, and send via Resend. OneSignal segments are push-only.</p>

    @if (session('deal_email_context'))
        @php $ctx = session('deal_email_context'); @endphp
        <div class="flash ok">
            Prefilling from deal event #{{ $ctx['event_id'] }}
            @if (!empty($ctx['set_number']))
                · set <code>{{ $ctx['set_number'] }}</code>
            @endif
            @if (!empty($ctx['discount']))
                · {{ $ctx['discount'] }}% off
            @endif
            @if (!empty($ctx['retailer']))
                · {{ $ctx['retailer'] }}
            @endif.
            Audience defaults to <strong>Subscribers</strong> — change it below before send.
            @if (!empty($ctx['wishlist_hint']))
                <br>{{ $ctx['wishlist_hint'] }}
            @endif
            @if (!empty($ctx['url']))
                <br><a href="{{ $ctx['url'] }}" target="_blank" rel="noopener">View retailer link</a>
            @endif
            · <a href="{{ route('deals.events') }}">Back to events</a>
        </div>
    @endif

    @if($errors->any())
        <div class="errors">
            <ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif

    <form method="post" action="{{ route('email.confirm') }}" class="panel">
        @csrf
        @if (old('deal_event_id'))
            <input type="hidden" name="deal_event_id" value="{{ old('deal_event_id') }}">
        @endif
        @include('partials.audience-builder')
        @include('partials.personalization')

        @if(($emailTemplates ?? collect())->isNotEmpty())
            <div class="field">
                <label for="load_template">Start from template</label>
                <select id="load_template" onchange="if (this.value) { const u = new URL(@json(route('email.create')), window.location.origin); u.searchParams.set('template', this.value); const keep = ['audience','segment']; keep.forEach(k => { const v = new URLSearchParams(window.location.search).get(k); if (v) u.searchParams.set(k, v); }); window.location = u.toString(); }">
                    <option value="">Blank email</option>
                    @foreach($emailTemplates as $tpl)
                        <option value="{{ $tpl->id }}" @selected((int) ($fromTemplate?->id) === (int) $tpl->id)>{{ $tpl->name }}</option>
                    @endforeach
                </select>
            </div>
        @endif

        <div class="field">
            <label for="name">Internal name (optional)</label>
            <input id="name" type="text" name="name" value="{{ old('name', $fromTemplate?->name) }}">
        </div>
        <div class="field">
            <label for="subject">Subject</label>
            @include('partials.chip-field', [
                'fieldId' => 'subject',
                'fieldName' => 'subject',
                'value' => old('subject', \App\Support\StatementHtml::subject(
                    $fromTemplate?->subject,
                    $fromTemplate?->body ?? '',
                    $fromTemplate?->name ?? '',
                )),
                'required' => true,
                'multiline' => false,
                'placeholder' => 'Type subject, tap tags below…',
                'dynamicValues' => $dynamicValues,
            ])
        </div>
        <div class="field">
            <label for="from_name">From name (optional)</label>
            <input id="from_name" type="text" name="from_name" value="{{ old('from_name') }}">
        </div>
        <div class="field">
            <label for="body">Body</label>
            @include('partials.chip-field', [
                'fieldId' => 'body',
                'fieldName' => 'body',
                'value' => old('body', \App\Support\StatementHtml::composeBodyFromTemplate($fromTemplate)),
                'required' => true,
                'multiline' => true,
                'placeholder' => 'Type your email, tap tags to insert…',
                'dynamicValues' => $dynamicValues,
                'allowLinks' => true,
            ])
        </div>

        @include('partials.youtube-embed-field', [
            'value' => old('youtube_url', $fromTemplate?->youtube_url),
        ])

        @include('partials.message-preview')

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
