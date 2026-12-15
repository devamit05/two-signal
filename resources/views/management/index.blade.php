@extends('layouts.app')

@section('title', 'Management')

@section('content')
    <h1>Management</h1>
    <p class="lede">
        Plan ceilings and connected app details for OneSignal.
        Remaining quota is not exposed by the API — these are the allowed limits for your plan.
    </p>

    @if($apiError)
        <div class="flash err">OneSignal API: {{ $apiError }}</div>
    @endif

    <div class="stats">
        <div class="stat">
            <div class="label">Plan</div>
            <div class="value">{{ $limits['plan_label'] }}</div>
        </div>
        <div class="stat">
            <div class="label">Create / cancel API</div>
            <div class="value">{{ number_format(collect($limits['api_limits'])->firstWhere('key', 'create_or_cancel_message')['allowed'] ?? 0) }}<span style="font-size:0.45em;font-weight:500;margin-left:0.25rem">/sec</span></div>
        </div>
        <div class="stat">
            <div class="label">Messageable</div>
            <div class="value">{{ number_format(data_get($app, 'messageable_players', 0)) }}</div>
        </div>
        <div class="stat">
            <div class="label">15‑min message cap</div>
            <div class="value">{{ number_format($limits['message_volume']['allowed']) }}</div>
        </div>
    </div>

    <div class="panel">
        <h2>API calls allowed</h2>
        <p class="hint" style="margin-top:0">
            Per app, from OneSignal’s published rate limits for the
            <strong>{{ $limits['plan_label'] }}</strong> plan
            (<code>ONESIGNAL_PLAN={{ $limits['plan'] }}</code>).
            Exceeding a limit returns HTTP <code>429</code> with <code>Retry-After</code>.
        </p>
        <table>
            <thead>
            <tr>
                <th>Endpoint group</th>
                <th>Allowed</th>
                <th>Notes</th>
            </tr>
            </thead>
            <tbody>
            @foreach($limits['api_limits'] as $row)
                <tr>
                    <td><strong>{{ $row['label'] }}</strong></td>
                    <td style="white-space:nowrap">
                        <strong>{{ number_format($row['allowed']) }}</strong>
                        <span class="muted">{{ $row['unit'] }}</span>
                    </td>
                    <td class="muted">{{ $row['notes'] ?: '—' }}</td>
                </tr>
            @endforeach
            <tr>
                <td>
                    <strong>Application message volume</strong>
                    <div class="muted" style="font-size:0.82rem;margin-top:0.2rem">
                        {{ $limits['message_volume']['multiplier'] }}× subscribed · {{ $limits['message_volume']['window'] }}
                    </div>
                </td>
                <td style="white-space:nowrap">
                    <strong>{{ number_format($limits['message_volume']['allowed']) }}</strong>
                    <span class="muted">messages / {{ $limits['message_volume']['window'] }}</span>
                </td>
                <td class="muted">
                    Based on {{ number_format($limits['message_volume']['subscribed']) }} messageable players.
                    {{ $limits['message_volume']['notes'] }}
                </td>
            </tr>
            </tbody>
        </table>
        <p class="hint" style="margin-bottom:0">
            Change plan display with <code>ONESIGNAL_PLAN=free</code> or <code>paid</code> in <code>.env</code>
            (OneSignal does not return plan tier over the REST API).
        </p>
    </div>

    <div class="grid-2">
        <div class="panel">
            <h2>Connected app</h2>
            @if($app)
                <table>
                    <tbody>
                    <tr>
                        <td class="muted">Name</td>
                        <td><strong>{{ $app['name'] ?? '—' }}</strong></td>
                    </tr>
                    <tr>
                        <td class="muted">App ID</td>
                        <td><code>{{ $app['id'] ?? config('onesignal.app_id') }}</code></td>
                    </tr>
                    <tr>
                        <td class="muted">Organization</td>
                        <td><code>{{ $app['organization_id'] ?? '—' }}</code></td>
                    </tr>
                    <tr>
                        <td class="muted">Players</td>
                        <td>{{ number_format($app['players'] ?? 0) }}</td>
                    </tr>
                    <tr>
                        <td class="muted">Messageable</td>
                        <td>{{ number_format($app['messageable_players'] ?? 0) }}</td>
                    </tr>
                    <tr>
                        <td class="muted">Created</td>
                        <td>{{ isset($app['created_at']) ? \Illuminate\Support\Carbon::parse($app['created_at'])->toDayDateTimeString() : '—' }}</td>
                    </tr>
                    <tr>
                        <td class="muted">Updated</td>
                        <td>{{ isset($app['updated_at']) ? \Illuminate\Support\Carbon::parse($app['updated_at'])->diffForHumans() : '—' }}</td>
                    </tr>
                    </tbody>
                </table>
            @else
                <p class="muted" style="margin:0">App details unavailable until the OneSignal API responds.</p>
            @endif
        </div>

        <div class="panel">
            <h2>Channels &amp; platforms</h2>
            @if(count($channels))
                <table>
                    <thead>
                    <tr>
                        <th>Channel</th>
                        <th>Status</th>
                        <th>Platforms</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach($channels as $channel)
                        <tr>
                            <td><strong>{{ strtoupper($channel['name']) }}</strong></td>
                            <td>
                                <span class="pill {{ $channel['enabled'] ? 'sent' : 'cancelled' }}">
                                    {{ $channel['enabled'] ? 'enabled' : 'off' }}
                                </span>
                            </td>
                            <td class="muted">{{ $channel['platforms'] ? implode(', ', $channel['platforms']) : '—' }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            @endif

            <h2 style="margin-top:1.25rem">Credential status</h2>
            <table>
                <tbody>
                @foreach($platforms as $platform)
                    <tr>
                        <td>{{ $platform['label'] }}</td>
                        <td>
                            <span class="pill {{ $platform['configured'] ? 'sent' : 'cancelled' }}">
                                {{ $platform['configured'] ? 'configured' : 'missing' }}
                            </span>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <div class="panel">
        <h2>Integrations</h2>
        <table>
            <thead>
            <tr>
                <th>Service</th>
                <th>Status</th>
                <th>Detail</th>
            </tr>
            </thead>
            <tbody>
            @foreach($integrations as $item)
                <tr>
                    <td><strong>{{ $item['label'] }}</strong></td>
                    <td>
                        <span class="pill {{ in_array($item['status'], ['connected', 'configured'], true) ? 'sent' : 'cancelled' }}">
                            {{ $item['status'] }}
                        </span>
                    </td>
                    <td class="muted">{{ $item['detail'] }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
@endsection
