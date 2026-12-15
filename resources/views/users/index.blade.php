@extends('layouts.app')

@section('title', 'Users')

@section('content')
    <h1>Users</h1>
    <p class="lede">Local profiles used for targeting. Each row maps to name, app user id, OneSignal id, RevenueCat id, collection, wishlist, favourite theme, subscriber status, first/last seen, and platform.</p>

    <div class="stats">
        <div class="stat"><div class="label">Total</div><div class="value">{{ number_format($stats['total']) }}</div></div>
        <div class="stat"><div class="label">Subscribers</div><div class="value">{{ number_format($stats['subscribers']) }}</div></div>
        <div class="stat"><div class="label">iOS</div><div class="value">{{ number_format($stats['ios']) }}</div></div>
        <div class="stat"><div class="label">Android</div><div class="value">{{ number_format($stats['android']) }}</div></div>
    </div>

    <form method="get" class="panel" style="margin-bottom:1rem">
        <div class="grid-2">
            <div class="field">
                <label for="q">Search</label>
                <input id="q" type="text" name="q" value="{{ $filters['q'] }}" placeholder="Name, user id, OneSignal, RevenueCat, theme">
            </div>
            <div class="field">
                <label for="theme">Favourite theme</label>
                <select id="theme" name="theme">
                    <option value="">Any</option>
                    @foreach($themes as $theme)
                        <option value="{{ $theme }}" @selected($filters['theme'] === $theme)>{{ $theme }}</option>
                    @endforeach
                </select>
            </div>
            <div class="field">
                <label for="subscriber">Subscriber</label>
                <select id="subscriber" name="subscriber">
                    <option value="" @selected($filters['subscriber'] === '')>Any</option>
                    <option value="yes" @selected($filters['subscriber'] === 'yes')>Subscribers</option>
                    <option value="no" @selected($filters['subscriber'] === 'no')>Non-subscribers</option>
                </select>
            </div>
            <div class="field">
                <label for="platform">Platform</label>
                <select id="platform" name="platform">
                    <option value="" @selected($filters['platform'] === '')>Any</option>
                    <option value="ios" @selected($filters['platform'] === 'ios')>iOS</option>
                    <option value="android" @selected($filters['platform'] === 'android')>Android</option>
                </select>
            </div>
        </div>
        <button class="btn primary" type="submit">Filter</button>
        <a class="btn" href="{{ route('users.index') }}">Reset</a>
    </form>

    <div class="panel" style="overflow-x:auto">
        <table>
            <thead>
            <tr>
                <th>Name</th>
                <th>User ID</th>
                <th>Platform</th>
                <th>Subscriber</th>
                <th>Theme</th>
                <th>Collection</th>
                <th>Wishlist</th>
                <th>Last seen</th>
                <th></th>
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
                    <td>{{ $user->favourite_theme ?: '—' }}</td>
                    <td>{{ $user->collectionCount() }}</td>
                    <td>{{ $user->wishlistCount() }}</td>
                    <td class="muted">{{ $user->last_seen?->diffForHumans() ?? '—' }}</td>
                    <td>
                        <a class="btn push" href="{{ route('push.create', ['segment' => $user->platform ? 'platform_'.$user->platform : 'all']) }}">Push</a>
                    </td>
                </tr>
            @empty
                <tr><td colspan="9" class="muted">No users found. Point this app at your existing <code>app_users</code> database, or run migrations locally.</td></tr>
            @endforelse
            </tbody>
        </table>
        <div style="margin-top:1rem">{{ $users->links() }}</div>
    </div>
@endsection
