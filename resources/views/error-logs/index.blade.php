@extends('layouts.app')

@section('title', 'Error logs')

@section('content')
    <h1>Error logs</h1>
    <p class="lede">
        Recent errors written by this app
        @if($logFile)
            to <code>{{ $logFile }}</code>.
        @else
            . No log file has been written yet.
        @endif
        A Cloudflare timeout happens before the app can finish, so that page will not appear here unless Laravel also recorded an exception.
    </p>

    @forelse($entries as $entry)
        <div class="panel" style="margin-bottom:0.75rem">
            <div style="display:flex;gap:0.75rem;align-items:baseline;flex-wrap:wrap">
                <strong>{{ $entry['level'] }}</strong>
                <span class="muted">{{ $entry['time'] }}</span>
            </div>
            <pre style="margin:0.75rem 0 0;white-space:pre-wrap">{{ $entry['message'] }}</pre>
        </div>
    @empty
        <div class="panel">
            <p class="muted" style="margin:0">No errors in the recent log.</p>
        </div>
    @endforelse
@endsection
