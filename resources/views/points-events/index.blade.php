@extends('layouts.app')

@section('title', 'Subscriber points')

@section('content')
    <p class="hint" style="margin:0 0 0.45rem"><a href="{{ route('journeys.index') }}">Journeys</a></p>
    <h1>Subscriber points queue</h1>
    <p class="lede">
        BrickSearch credits points in the database, then sets <code>notify_pending</code>.
        This desk checks that cell daily and sends the OneSignal balance tag plus the deposit push.
    </p>

    <div class="stats">
        <div class="stat">
            <div class="label">Pending</div>
            <div class="value">{{ number_format($stats['pending']) }}</div>
        </div>
        <div class="stat">
            <div class="label">Sent</div>
            <div class="value">{{ number_format($stats['sent']) }}</div>
        </div>
        <div class="stat">
            <div class="label">Retrying</div>
            <div class="value">{{ number_format($stats['failed']) }}</div>
        </div>
        <div class="stat">
            <div class="label">Daily check</div>
            <div class="value" style="font-size:1.15rem;padding-top:0.45rem">{{ sprintf('%02d:00', config('subscriber_points.dispatch_hour')) }}</div>
        </div>
    </div>

    <div class="actions">
        <a class="btn {{ $status === '' ? 'primary' : '' }}" href="{{ route('points-events.index') }}">All</a>
        <a class="btn {{ $status === 'pending' ? 'primary' : '' }}" href="{{ route('points-events.index', ['status' => 'pending']) }}">Pending</a>
        <a class="btn {{ $status === 'sent' ? 'primary' : '' }}" href="{{ route('points-events.index', ['status' => 'sent']) }}">Sent</a>
        <form method="post" action="{{ route('points-events.dispatch') }}" onsubmit="return confirm('Process all pending events now?')">
            @csrf
            <button class="btn primary" type="submit" {{ $stats['pending'] === 0 ? 'disabled' : '' }}>Process pending now</button>
        </form>
    </div>

    <div class="panel" style="overflow-x:auto">
        <h2>Hand-off rows</h2>
        <p class="hint" style="margin-top:0">
            Credit job writes <code>user_id</code>, <code>points_added</code>, <code>balance_after</code>,
            <code>reason=subscriber_reward</code>, <code>notify_pending=1</code>.
        </p>
        <table>
            <thead>
            <tr>
                <th>User</th>
                <th>Points</th>
                <th>Balance</th>
                <th>Reason</th>
                <th>Cell</th>
                <th>When</th>
            </tr>
            </thead>
            <tbody>
            @forelse($events as $event)
                <tr>
                    <td>
                        <code>{{ $event->user_id }}</code>
                        @if($event->last_error)
                            <div class="muted" style="margin-top:0.25rem">{{ $event->last_error }}</div>
                        @endif
                    </td>
                    <td>+{{ number_format($event->points_added) }}</td>
                    <td>{{ $event->balance_after !== null ? number_format($event->balance_after) : '—' }}</td>
                    <td>{{ $event->reason }}</td>
                    <td>
                        @if($event->notify_pending)
                            <span class="pill queued">pending</span>
                            @if($event->attempts)
                                <span class="pill failed">{{ $event->attempts }} tries</span>
                            @endif
                        @else
                            <span class="pill sent">sent</span>
                        @endif
                    </td>
                    <td class="muted">
                        {{ $event->created_at?->format('Y-m-d H:i') }}
                        @if($event->processed_at)
                            <div>sent {{ $event->processed_at->diffForHumans() }}</div>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="muted">No credit events yet. The points job inserts a row when it awards Subscriber Reward.</td></tr>
            @endforelse
            </tbody>
        </table>
        <div style="margin-top:1rem">{{ $events->links() }}</div>
    </div>
@endsection
