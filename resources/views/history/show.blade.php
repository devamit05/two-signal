@extends('layouts.app')

@section('title', $campaign->name ?: 'Campaign')

@section('content')
    <h1>{{ $campaign->name ?: ($campaign->heading ?: $campaign->subject) }}</h1>
    <p class="lede">
        <span class="pill {{ $campaign->channel }}">{{ $campaign->channel }}</span>
        <span class="pill {{ $campaign->status }}">{{ $campaign->status }}</span>
        @if($campaign->onesignal_id)
            · OneSignal ID <code>{{ $campaign->onesignal_id }}</code>
        @endif
    </p>

    <div class="actions">
        <a class="btn" href="{{ route('history.index') }}">Back to history</a>
        @if($campaign->onesignal_id && in_array($campaign->status, ['scheduled', 'queued', 'sent'], true))
            <form method="post" action="{{ route('history.cancel', $campaign) }}" onsubmit="return confirm('Cancel this notification in OneSignal?')">
                @csrf
                <button class="btn danger" type="submit">Cancel in OneSignal</button>
            </form>
        @endif
    </div>

    @if($apiError)
        <div class="flash err">Could not refresh from OneSignal: {{ $apiError }}</div>
    @endif

    <div class="grid-2">
        <div class="panel">
            <h2>Local record</h2>
            <p><strong>Heading / subject:</strong> {{ $campaign->heading ?: $campaign->subject }}</p>
            <p><strong>Audience:</strong> {{ $campaign->audience }}@if($campaign->segment) ({{ $campaign->segment }})@endif</p>
            <p><strong>Recipients:</strong> {{ $campaign->recipients ?? '—' }}</p>
            <p><strong>Scheduled:</strong> {{ $campaign->scheduled_at?->toDayDateTimeString() ?? '—' }}</p>
            <p><strong>Sent:</strong> {{ $campaign->sent_at?->toDayDateTimeString() ?? '—' }}</p>
            @if($campaign->error_message)
                <p style="color:var(--danger)"><strong>Error:</strong> {{ $campaign->error_message }}</p>
            @endif
            <div style="margin-top:1rem;white-space:pre-wrap">{{ $campaign->body }}</div>
            @if(!empty($campaign->payload['big_picture']))
                <div style="margin-top:0.85rem">
                    <img src="{{ $campaign->payload['big_picture'] }}" alt="Push image" style="display:block;max-width:22rem;width:100%;height:auto;border-radius:10px;border:1px solid var(--line)">
                </div>
            @endif
            @if(!empty($campaign->payload['youtube_url']))
                <p class="hint" style="margin-top:0.75rem">
                    YouTube:
                    <a href="{{ $campaign->payload['youtube_url'] }}" target="_blank" rel="noopener">{{ $campaign->payload['youtube_url'] }}</a>
                </p>
            @endif
        </div>
        <div class="panel">
            <h2>OneSignal response</h2>
            @if($remote)
                <p><strong>Successful:</strong> {{ data_get($remote, 'successful', '—') }}</p>
                <p><strong>Failed:</strong> {{ data_get($remote, 'failed', '—') }}</p>
                <p><strong>Converted:</strong> {{ data_get($remote, 'converted', '—') }}</p>
                <p><strong>Remaining:</strong> {{ data_get($remote, 'remaining', '—') }}</p>
            @endif
            <pre>{{ json_encode($remote ?: $campaign->response, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre>
        </div>
    </div>
@endsection
