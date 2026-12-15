@extends('layouts.app')

@section('title', $user->displayName())

@section('content')
    <h1>{{ $user->displayName() }}</h1>
    <p class="lede">
        @if($user->isActiveSubscriber())
            <span class="pill sent">subscriber</span>
        @else
            <span class="pill draft">non-subscriber</span>
        @endif
        @if($user->platform)
            <span class="pill {{ $user->platform === 'ios' ? 'push' : 'email' }}">{{ $user->platform }}</span>
        @endif
        @include('partials.channel-badges', ['person' => $user])
    </p>

    <div class="actions">
        <a class="btn" href="{{ route('users.index') }}">Back to users</a>
        @if($user->favourite_theme)
            <a class="btn push" href="{{ route('push.create', ['segment' => 'theme:'.$user->favourite_theme]) }}">Push · theme {{ $user->favourite_theme }}</a>
        @endif
        @if($user->platform)
            <a class="btn push" href="{{ route('push.create', ['segment' => 'platform_'.$user->platform]) }}">Push · {{ $user->platform }}</a>
        @endif
        <a class="btn email" href="{{ route('email.create', ['segment' => $user->isActiveSubscriber() ? 'subscribers' : 'non_subscribers']) }}">Email · {{ $user->isActiveSubscriber() ? 'subscribers' : 'non-subscribers' }}</a>
    </div>

    <div class="grid-2">
        <div class="panel">
            <h2>Identity</h2>
            <p><strong>Name:</strong> {{ $user->name ?: '—' }}</p>
            <p><strong>User ID:</strong> <code>{{ $user->user_id }}</code></p>
            <p><strong>OneSignal ID:</strong> <code>{{ $user->onesignal_id ?: '—' }}</code></p>
            <p><strong>RevenueCat ID:</strong> <code>{{ $user->revenuecat_id ?: '—' }}</code></p>
            <p><strong>Favourite theme:</strong> {{ $user->favourite_theme ?: '—' }}</p>
            <p><strong>First seen:</strong> {{ $user->first_seen?->toDayDateTimeString() ?? '—' }}</p>
            <p><strong>Last seen:</strong> {{ $user->last_seen?->toDayDateTimeString() ?? '—' }}</p>
            <p><strong>Cached credits:</strong> {{ is_array($user->tags) && isset($user->tags['points']) ? number_format((int) $user->tags['points']) : '—' }}</p>
            <p><strong>OneSignal tags:</strong>
                @if(is_array($user->tags) && count($user->tags))
                    @foreach($user->tags as $k => $v)
                        <span class="pill draft" style="margin:0.15rem">{{ $k }}={{ is_bool($v) ? ($v ? 'true' : 'false') : $v }}</span>
                    @endforeach
                @else
                    —
                @endif
            </p>
        </div>
        <div class="panel">
            <h2>Collection ({{ $user->collectionCount() }})</h2>
            @if($user->collectionCount())
                <pre>{{ json_encode($user->collection, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre>
            @else
                <p class="muted">Empty</p>
            @endif
            <h2 style="margin-top:1.25rem">Wishlist ({{ $user->wishlistCount() }})</h2>
            @if($user->wishlistCount())
                <pre>{{ json_encode($user->wishlist, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre>
            @else
                <p class="muted">Empty</p>
            @endif
        </div>
    </div>
@endsection
