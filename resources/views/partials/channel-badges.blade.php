@php($channel = $channelReadiness->for($person))
<span class="channel-badges" style="display:inline-flex;gap:0.25rem;flex-wrap:wrap">
    <span class="pill {{ $channel['email'] ? 'sent' : 'failed' }}" title="{{ $channel['email_title'] }}">{{ $channel['email_label'] }}</span>
    <span class="pill {{ $channel['push'] ? 'sent' : 'failed' }}" title="{{ $channel['push_title'] }}">{{ $channel['push_label'] }}</span>
</span>
