@extends('layouts.app')

@section('title', 'Confirm '.$channel)

@section('content')
    <h1>Confirm {{ $channel === 'push' ? 'push' : 'email' }}</h1>
    <p class="lede">Review the details below. Nothing has been sent yet.</p>

    <div class="stats" style="grid-template-columns: repeat(3, minmax(0, 1fr));">
        <div class="stat">
            <div class="label">Recipients</div>
            <div class="value">
                @if(!empty($audience['is_onesignal_segments']))
                    OS
                @else
                    {{ number_format($audience['recipient_count']) }}
                @endif
            </div>
        </div>
        <div class="stat">
            <div class="label">Channel</div>
            <div class="value" style="font-size:1.25rem;margin-top:0.55rem">{{ strtoupper($channel) }}</div>
        </div>
        <div class="stat">
            <div class="label">When</div>
            <div class="value" style="font-size:1.05rem;margin-top:0.55rem">
                {{ ! empty($data['send_after'] ?? null) ? \Illuminate\Support\Carbon::parse($data['send_after'])->format('j M Y, H:i') : 'Send now' }}
            </div>
        </div>
    </div>

    <div class="panel">
        <h2>Audience</h2>
        <p style="margin:0;font-size:1.05rem">{{ $audience['audience_label'] }}</p>
        @if(!empty($audience['is_onesignal_segments']))
            <p class="hint">
                Using OneSignal’s pre-created segments via <code>included_segments</code>.
                OneSignal resolves who is in UK / USA / ROW / iOS / Android (etc.) at send time.
                Multiple selected segments are OR’d.
            </p>
            <p class="hint" style="margin-bottom:0">
                Exact recipient count is determined by OneSignal when the {{ $channel }} is created.
            </p>
        @elseif($channel === 'email')
            <p class="hint">
                This email will be sent as HTML via Resend to users who have an email address.
            </p>
            <p class="hint" style="margin-bottom:0">
                This email will be sent to
                <strong>{{ number_format($audience['recipient_count']) }}</strong>
                {{ \Illuminate\Support\Str::plural('person', $audience['recipient_count']) }}
                (recipients without an email are skipped).
            </p>
        @elseif($audience['is_broadcast'])
            <p class="hint">Broadcast to everyone via OneSignal’s subscribed-users segment (local match count shown above).</p>
            <p class="hint" style="margin-bottom:0">
                This {{ $channel }} will be sent to
                <strong>{{ number_format($audience['recipient_count']) }}</strong>
                {{ \Illuminate\Support\Str::plural('person', $audience['recipient_count']) }}.
            </p>
        @else
            <p class="hint">
                Built like OneSignal filters: values in the same group are “any of”, and different groups / tags all must match.
            </p>
            <p class="hint" style="margin-bottom:0">
                This {{ $channel }} will be sent to
                <strong>{{ number_format($audience['recipient_count']) }}</strong>
                {{ \Illuminate\Support\Str::plural('person', $audience['recipient_count']) }}.
            </p>
        @endif
    </div>

    <div class="panel">
        <h2>Message</h2>
        @if($channel === 'push')
            <div class="field" style="margin-bottom:0.75rem">
                <div class="muted" style="font-size:0.75rem;text-transform:uppercase;letter-spacing:0.06em;font-weight:700">Title</div>
                <div style="font-weight:700;margin-top:0.25rem;white-space:pre-wrap">{{ $data['heading'] }}</div>
            </div>
            <div class="field" style="margin-bottom:0.75rem">
                <div class="muted" style="font-size:0.75rem;text-transform:uppercase;letter-spacing:0.06em;font-weight:700">Body</div>
                <div style="margin-top:0.25rem;white-space:pre-wrap">{{ $data['body'] }}</div>
            </div>
            @if(! empty($data['image_url'] ?? null))
                <div class="field" style="margin-bottom:0.75rem">
                    <div class="muted" style="font-size:0.75rem;text-transform:uppercase;letter-spacing:0.06em;font-weight:700">Image</div>
                    <img src="{{ $data['image_url'] }}" alt="Push image" style="display:block;margin-top:0.45rem;max-width:22rem;width:100%;height:auto;border-radius:10px;border:1px solid var(--line)">
                    <code style="display:block;margin-top:0.4rem;font-size:0.78rem;word-break:break-all">{{ $data['image_url'] }}</code>
                </div>
            @endif
            @if(! empty($data['url'] ?? null))
                <div class="field" style="margin-bottom:0">
                    <div class="muted" style="font-size:0.75rem;text-transform:uppercase;letter-spacing:0.06em;font-weight:700">Launch URL</div>
                    <code>{{ $data['url'] }}</code>
                </div>
            @endif
        @else
            <div class="field" style="margin-bottom:0.75rem">
                <div class="muted" style="font-size:0.75rem;text-transform:uppercase;letter-spacing:0.06em;font-weight:700">Subject</div>
                <div style="font-weight:700;margin-top:0.25rem;white-space:pre-wrap">{{ $previewSubject ?? $data['subject'] }}</div>
                @if(($previewSubject ?? $data['subject']) !== $data['subject'])
                    <p class="hint" style="margin:0.35rem 0 0">Filled in for the first recipient. Each person gets their own values when the email sends.</p>
                @endif
            </div>
            @if(! empty($data['from_name'] ?? null))
                <div class="field" style="margin-bottom:0.75rem">
                    <div class="muted" style="font-size:0.75rem;text-transform:uppercase;letter-spacing:0.06em;font-weight:700">From</div>
                    <div style="margin-top:0.25rem">{{ $data['from_name'] }}</div>
                </div>
            @endif
            <div class="field" style="margin-bottom:0">
                <div class="muted" style="font-size:0.75rem;text-transform:uppercase;letter-spacing:0.06em;font-weight:700">Body</div>
                <div style="margin-top:0.25rem;border:1px solid var(--line);border-radius:8px;padding:0.85rem;background:#fff">{!! $emailPreviewHtml ?? e($data['body']) !!}</div>
            </div>
            @if(!empty($youtube))
                <p class="hint" style="margin:0.75rem 0 0">YouTube embed · {{ $youtube->watchUrl() }}</p>
            @endif
        @endif
    </div>

    @if(!empty($dataFeeds))
        <div class="panel">
            <h2>Data feeds referenced</h2>
            <p style="margin:0">{{ implode(', ', $dataFeeds) }}</p>
        </div>
    @endif

    <div class="actions" style="gap:0.75rem">
        <form method="post" action="{{ $publishRoute }}">
            @csrf
            @include('partials.hidden-fields', ['fields' => $fields])
            <input type="hidden" name="confirmed" value="1">
            <button class="btn primary" type="submit">
                {{ ! empty($data['send_after'] ?? null) ? 'Confirm schedule' : 'Publish' }}
                to {{ number_format($audience['recipient_count']) }}
                {{ \Illuminate\Support\Str::plural('person', $audience['recipient_count']) }}
            </button>
        </form>

        <form method="post" action="{{ $editRoute }}">
            @csrf
            @include('partials.hidden-fields', ['fields' => $fields])
            <button class="btn" type="submit">Back to edit</button>
        </form>
    </div>
@endsection
