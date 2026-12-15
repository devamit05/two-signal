@extends('layouts.app')

@section('title', $title)

@section('content')
    <h1>{{ $title }}</h1>
    <p class="lede">{{ $rules }}</p>
    @if(!empty($matchedFromOneSignal))
        <p class="hint">This list is the people already saved for this audience. Opening it does not contact OneSignal.</p>
    @endif
    @if(!empty($saveFirst))
        <div class="panel">
            <h2>Save this audience first</h2>
            <p class="lede" style="margin:0">This name list is not stored yet, so there is nobody to show. Use Save audience, then press Refresh from OneSignal. That stores the matching people in Supabase.</p>
        </div>
    @endif
    @if(!empty($loadingMembers))
        <div class="flash ok" id="members-loading">Loading members in the background. You will be alerted when they are ready.</div>
    @elseif(!empty($needsRefresh))
        <p class="hint">Nobody is listed yet. Press Refresh from OneSignal to load the matching people in the background.</p>
    @endif
    @if(!empty($matchError))
        <div class="flash err">{{ $matchError }}</div>
    @endif

    <div class="actions">
        <a class="btn" href="{{ route('segments.index') }}">Back to segments</a>
        @if($audience && $audience->refreshesFromOneSignal())
            <form method="post" action="{{ route('segments.local.refresh', $audience) }}" style="display:inline">
                @csrf
                <button class="btn primary" type="submit">Refresh from OneSignal</button>
            </form>
        @endif
        @if($audience)
            <a class="btn push" href="{{ route('push.create', ['audience' => $audience->id]) }}">Push</a>
            <a class="btn email" href="{{ route('email.create', ['audience' => $audience->id]) }}">Email</a>
        @elseif(! $onesignalOnly)
            <a class="btn push" href="{{ route('push.create', ['segment' => $keys[0] ?? 'all']) }}">Push</a>
            <a class="btn email" href="{{ route('email.create', ['segment' => $keys[0] ?? 'all']) }}">Email</a>
        @endif
    </div>

    @if($onesignalOnly)
        <div class="panel">
            <h2>Membership stays in OneSignal</h2>
            <p class="lede" style="margin:0">
                This is a device segment. OneSignal decides who is in it when a push sends, so Twosignal cannot list those people here.
                Local audiences — subscription, platform, tags, first seen, last seen — can be opened and searched.
            </p>
        </div>
    @elseif(empty($saveFirst))
        <form method="get" class="panel" action="{{ route('segments.members') }}">
            @if($audience)
                <input type="hidden" name="audience" value="{{ $audience->id }}">
            @else
                @foreach($keys as $key)
                    <input type="hidden" name="segment_keys[]" value="{{ $key }}">
                @endforeach
                @foreach($tags as $index => $tag)
                    <input type="hidden" name="tag_filters[{{ $index }}][key]" value="{{ $tag['key'] }}">
                    <input type="hidden" name="tag_filters[{{ $index }}][value]" value="{{ $tag['value'] }}">
                @endforeach
            @endif
            <div class="field" style="margin-bottom:0.75rem">
                <label for="q">Search this audience</label>
                <input id="q" type="text" name="q" value="{{ $search }}" placeholder="Name, Firebase uid, OneSignal id, tag">
            </div>
            <button class="btn primary" type="submit">Search</button>
            <a class="btn" href="{{ route('segments.members', $audience ? ['audience' => $audience->id] : ['segment_keys' => $keys, 'tag_filters' => $tags]) }}">Reset</a>
            <p class="hint">
                @if(!empty($needsRefresh))
                    Not refreshed yet.
                @elseif($audienceMembers)
                    {{ number_format($audienceMembers->total()) }} matching {{ $audienceMembers->total() === 1 ? 'person' : 'people' }}.
                @elseif($users)
                    {{ number_format($users->total()) }} matching {{ $users->total() === 1 ? 'person' : 'people' }}.
                @endif
            </p>
        </form>

        <div class="panel" style="overflow-x:auto">
            @if($audienceMembers)
                <table>
                    <thead>
                    <tr>
                        <th>Name</th>
                        <th>Firebase uid</th>
                        <th>OneSignal id</th>
                        <th>RevenueCat id</th>
                        <th>Currency</th>
                        <th>Product</th>
                        @foreach($tagColumns as $column)
                            <th>{{ $column }}</th>
                        @endforeach
                        <th>Imported</th>
                    </tr>
                    </thead>
                    <tbody>
                    @forelse($audienceMembers as $member)
                        <tr>
                            <td>
                                {{ $member->displayName() }}
                                <div style="margin-top:0.35rem">@include('partials.channel-badges', ['person' => $member])</div>
                            </td>
                            <td><code>{{ $member->firebase_uid ?: '—' }}</code></td>
                            <td><code>{{ $member->onesignal_player_id ?: '—' }}</code></td>
                            <td><code>{{ $member->revenuecat_id ?: '—' }}</code></td>
                            <td>{{ $member->currency ?: '—' }}</td>
                            <td><code>{{ $member->product_id ?: '—' }}</code></td>
                            @foreach($tagColumns as $column)
                                <td>{{ filled($member->getAttribute($column)) ? $member->getAttribute($column) : '—' }}</td>
                            @endforeach
                            <td class="muted">{{ $member->updated_at?->diffForHumans() ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="{{ 7 + count($tagColumns) }}" class="muted">No one in this audience{{ $search !== '' ? ' matches that search' : '' }}.</td></tr>
                    @endforelse
                    </tbody>
                </table>
                <div style="margin-top:1rem">{{ $audienceMembers->links() }}</div>
            @elseif($users)
                <table>
                    <thead>
                    <tr>
                        <th>Name</th>
                        <th>User ID</th>
                        <th>Platform</th>
                        <th>Subscriber</th>
                        <th>Tags</th>
                        <th>Last seen</th>
                    </tr>
                    </thead>
                    <tbody>
                    @forelse($users as $user)
                        <tr>
                            <td>
                                <a href="{{ route('users.show', $user) }}">{{ $user->displayName() }}</a>
                                <div style="margin-top:0.35rem">@include('partials.channel-badges', ['person' => $user])</div>
                            </td>
                            <td><code>{{ $user->user_id }}</code></td>
                            <td>{{ $user->platform ?: '—' }}</td>
                            <td>
                                @if($user->isActiveSubscriber())
                                    <span class="pill sent">subscriber</span>
                                @else
                                    <span class="pill draft">free</span>
                                @endif
                            </td>
                            <td>
                                @if(is_array($user->tags) && $user->tags !== [])
                                    @foreach($user->tags as $tagKey => $tagValue)
                                        <span class="pill draft" style="margin:0.1rem">{{ $tagKey }}={{ is_bool($tagValue) ? ($tagValue ? 'true' : 'false') : (is_scalar($tagValue) ? $tagValue : json_encode($tagValue)) }}</span>
                                    @endforeach
                                @else
                                    <span class="muted">—</span>
                                @endif
                            </td>
                            <td class="muted">{{ $user->last_seen?->diffForHumans() ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="muted">No one in this audience{{ $search !== '' ? ' matches that search' : '' }}.</td></tr>
                    @endforelse
                    </tbody>
                </table>
                <div style="margin-top:1rem">{{ $users->links() }}</div>
            @endif
        </div>
    @endif
@endsection

@if(!empty($loadingMembers) && $audience)
@push('scripts')
<script>
    (function () {
        const url = @json(route('segments.local.refresh-status', $audience));
        const timer = setInterval(async () => {
            try {
                const response = await fetch(url, { headers: { 'Accept': 'application/json' } });
                const data = await response.json();
                if (data.status === 'running') return;
                clearInterval(timer);
                alert(data.message || (data.status === 'failed' ? 'Loading members failed.' : 'Members are ready.'));
                const next = new URL(window.location.href);
                next.searchParams.delete('loading');
                window.location.assign(next.toString());
            } catch (error) {
                clearInterval(timer);
            }
        }, 4000);
    })();
</script>
@endpush
@endif
