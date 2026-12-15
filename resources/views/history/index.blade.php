@extends('layouts.app')

@section('title', 'History')

@section('content')
    <h1>Send history</h1>
    <p class="lede">Campaigns recorded locally when you send from this dashboard.</p>

    <div class="actions">
        <a class="btn {{ $channel === '' ? 'primary' : '' }}" href="{{ route('history.index') }}">All</a>
        <a class="btn {{ $channel === 'push' ? 'primary' : '' }}" href="{{ route('history.index', ['channel' => 'push']) }}">Push</a>
        <a class="btn {{ $channel === 'email' ? 'primary' : '' }}" href="{{ route('history.index', ['channel' => 'email']) }}">Email</a>
    </div>

    <div class="panel" style="overflow-x:auto">
        <table>
            <thead>
            <tr>
                <th>Campaign</th>
                <th>Channel</th>
                <th>Status</th>
                <th>Recipients</th>
                <th>When</th>
            </tr>
            </thead>
            <tbody>
            @forelse($campaigns as $c)
                <tr>
                    <td><a href="{{ route('history.show', $c) }}">{{ $c->name ?: ($c->heading ?: $c->subject ?: 'Untitled') }}</a></td>
                    <td><span class="pill {{ $c->channel }}">{{ $c->channel }}</span></td>
                    <td><span class="pill {{ $c->status }}">{{ $c->status }}</span></td>
                    <td>{{ $c->recipients ?? '—' }}</td>
                    <td class="muted">{{ $c->created_at?->format('Y-m-d H:i') }}</td>
                </tr>
            @empty
                <tr><td colspan="5" class="muted">No campaigns yet.</td></tr>
            @endforelse
            </tbody>
        </table>
        <div style="margin-top:1rem">{{ $campaigns->links() }}</div>
    </div>
@endsection
