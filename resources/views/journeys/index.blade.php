@extends('layouts.app')

@section('title', 'Journeys')

@section('content')
    @php
        $when = function (?string $value): string {
            if (! $value) {
                return '—';
            }
            try {
                return \Illuminate\Support\Carbon::parse($value)->diffForHumans();
            } catch (\Throwable) {
                return $value;
            }
        };
        $statePill = function (string $state): string {
            return match ($state) {
                'active' => 'sent',
                'scheduled', 'processing' => 'queued',
                'archived' => 'failed',
                default => 'draft',
            };
        };
        $audienceLabel = function (?string $kind): string {
            return match ($kind) {
                'segment' => 'Segment',
                'event_trigger' => 'Event trigger',
                default => '—',
            };
        };
    @endphp

    <h1>Journeys</h1>
    <p class="lede">OneSignal journeys plus the local points and deals programmes that run from this desk.</p>

    <div class="panel">
        <h2>Desk journeys</h2>
        <p class="hint" style="margin-top:0">These run in Twosignal. A billing issue from RevenueCat enrolls the person, then the scheduler sends the email.</p>
        @if ($deskJourneys->isEmpty())
            <p class="muted" style="margin:0.85rem 0 0">No desk journeys yet.</p>
        @else
            <div style="overflow-x:auto;margin-top:0.85rem">
                <table>
                    <thead>
                    <tr>
                        <th>Name</th>
                        <th>State</th>
                        <th>Trigger</th>
                        <th>Enrollments</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($deskJourneys as $journey)
                        <tr>
                            <td><strong>{{ $journey->name }}</strong></td>
                            <td><span class="pill {{ $statePill($journey->state) }}">{{ $journey->state }}</span></td>
                            <td class="muted">{{ $journey->trigger['event'] ?? '—' }}</td>
                            <td class="muted">{{ number_format($journey->enrollments_count) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        @if ($deskEnrollments->isNotEmpty())
            <h3 style="margin:1.15rem 0 0.4rem">Recent enrollments</h3>
            <div style="overflow-x:auto">
                <table>
                    <thead>
                    <tr>
                        <th>Person</th>
                        <th>Journey</th>
                        <th>State</th>
                        <th>Entered</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($deskEnrollments as $enrollment)
                        <tr>
                            <td>{{ $enrollment->appUser?->name ?: ($enrollment->appUser?->user_id ?: '—') }}</td>
                            <td class="muted">{{ $enrollment->journey->name }}</td>
                            <td><span class="pill {{ $statePill($enrollment->state === 'completed' ? 'active' : ($enrollment->state === 'exited' ? 'archived' : 'scheduled')) }}">{{ $enrollment->state }}</span></td>
                            <td class="muted">{{ $enrollment->entered_at?->diffForHumans() ?? '—' }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    <div class="panel">
        <div class="journey-section-head">
            <div>
                <h2>OneSignal journeys</h2>
                <p class="hint" style="margin:0.35rem 0 0">Imported from your OneSignal app. Open a journey to edit it in the OneSignal dashboard.</p>
            </div>
            <form method="post" action="{{ route('journeys.refresh') }}">
                @csrf
                <button class="btn" type="submit" @disabled(! $oneSignalConfigured)>Import from OneSignal</button>
            </form>
        </div>

        @if (! $oneSignalConfigured)
            <p class="muted" style="margin:0.85rem 0 0">OneSignal is not configured. Set <code>ONESIGNAL_APP_ID</code> and <code>ONESIGNAL_REST_API_KEY</code> in <code>.env</code>.</p>
        @elseif ($journeysError)
            <div class="flash err" style="margin:0.85rem 0 0">{{ $journeysError }}</div>
        @elseif (count($journeys) === 0)
            <p class="muted" style="margin:0.85rem 0 0">No journeys yet. Create them in OneSignal, then import.</p>
        @else
            <div style="overflow-x:auto;margin-top:0.85rem">
                <table>
                    <thead>
                    <tr>
                        <th>Name</th>
                        <th>State</th>
                        <th>Audience</th>
                        <th>Started</th>
                        <th>Updated</th>
                        <th></th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($journeys as $journey)
                        <tr>
                            <td>
                                <strong>{{ $journey['name'] }}</strong>
                                @if ($journey['created_source'])
                                    <div class="muted" style="font-size:0.78rem;margin-top:0.15rem">{{ str_replace('_', ' ', $journey['created_source']) }}</div>
                                @endif
                            </td>
                            <td><span class="pill {{ $statePill($journey['state']) }}">{{ $journey['state'] }}</span></td>
                            <td class="muted">{{ $audienceLabel($journey['audience_kind']) }}</td>
                            <td class="muted">{{ $when($journey['started_at']) }}</td>
                            <td class="muted">{{ $when($journey['updated_at']) }}</td>
                            <td style="white-space:nowrap;text-align:right">
                                <a class="btn" href="{{ $journey['dashboard_url'] }}" target="_blank" rel="noopener noreferrer">Open in OneSignal</a>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    <div class="panel">
        <h2>Local journeys</h2>
        <p class="hint" style="margin-top:0">These run in Twosignal, not as OneSignal journey graphs.</p>
        <div class="journey-local-grid">
            <a class="journey-local-card" href="{{ route('points-events.index') }}">
                <p class="journey-local-kicker">Points queue</p>
                <h3>Subscriber points</h3>
                <p>BrickSearch credits points, then this desk sends the balance tag and deposit push.</p>
                <p class="muted">{{ number_format($pointsPending) }} pending</p>
            </a>
            @if (\Illuminate\Support\Facades\Route::has('deals.index'))
                <a class="journey-local-card" href="{{ route('deals.index') }}">
                    <p class="journey-local-kicker">Deals</p>
                    <h3>Price-drop deals</h3>
                    <p>Retailer markdowns from Lego, John Lewis, and Zavvi, ready to email as a drop.</p>
                    <p class="muted">{{ number_format($dealsOnSale) }} on sale · {{ number_format($dealEvents24h) }} events in 24h</p>
                </a>
            @endif
        </div>
    </div>
@endsection

@push('styles')
<style>
    .journey-section-head {
        display: flex;
        flex-wrap: wrap;
        align-items: flex-start;
        justify-content: space-between;
        gap: 0.85rem;
    }
    .journey-section-head h2 { margin: 0; }
    .journey-local-grid {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 0.85rem;
        margin-top: 0.85rem;
    }
    @media (max-width: 720px) {
        .journey-local-grid { grid-template-columns: 1fr; }
    }
    .journey-local-card {
        display: block;
        background: var(--bg);
        border: 1px solid var(--line);
        border-radius: 14px;
        padding: 1.05rem 1.1rem;
        color: inherit;
        text-decoration: none;
        transition: background-color 0.15s ease, border-color 0.15s ease;
    }
    .journey-local-card:hover {
        background: #fff;
        border-color: rgba(0, 113, 227, 0.28);
        text-decoration: none;
    }
    .journey-local-kicker {
        margin: 0 0 0.3rem;
        font-size: 0.78rem;
        font-weight: 500;
        color: var(--muted);
    }
    .journey-local-card h3 {
        font-family: var(--display);
        font-size: 1.15rem;
        font-weight: 600;
        letter-spacing: -0.03em;
        margin: 0 0 0.35rem;
    }
    .journey-local-card p { margin: 0 0 0.55rem; color: var(--muted); }
    .journey-local-card p.muted { margin: 0; }
</style>
@endpush
