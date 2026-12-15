@extends('layouts.app')

@section('title', 'Deal events')

@section('content')
    <p class="hint" style="margin:0 0 0.45rem"><a href="{{ route('journeys.index') }}">Journeys</a> · <a href="{{ route('deals.index') }}">Deals</a></p>
    <h1>Price-change events</h1>
    <p class="lede">
        Emitted when a retailer fetch detects a sale start, discount change, or price change.
        Same data as <code>GET /api/deals/events</code>.
    </p>

    <div class="actions">
        <a class="btn" href="{{ route('deals.index') }}">← All deals</a>
    </div>

    <form method="get" class="panel">
        <div class="grid-2">
            <div class="field">
                <label for="retailer">Retailer</label>
                <select id="retailer" name="retailer">
                    <option value="">Any</option>
                    @foreach ($retailers as $retailer)
                        <option value="{{ $retailer->slug }}" @selected($filters['retailer'] === $retailer->slug)>{{ $retailer->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="field">
                <label for="event">Event type</label>
                <select id="event" name="event">
                    <option value="">Any</option>
                    @foreach ($eventTypes as $type)
                        <option value="{{ $type }}" @selected($filters['event'] === $type)>{{ $type }}</option>
                    @endforeach
                </select>
            </div>
            <div class="field">
                <label for="min_discount">Min discount %</label>
                <input id="min_discount" type="number" name="min_discount" min="0" max="100" value="{{ $filters['min_discount'] ?: '' }}" placeholder="30">
            </div>
            <div class="field">
                <label for="set_number">Set number</label>
                <input id="set_number" type="text" name="set_number" value="{{ $filters['set_number'] }}" placeholder="75313">
            </div>
        </div>
        <button class="btn primary" type="submit">Filter</button>
        <a class="btn" href="{{ route('deals.events') }}">Reset</a>
    </form>

    <div class="panel" style="overflow-x:auto">
        <table>
            <thead>
            <tr>
                <th>When</th>
                <th>Event</th>
                <th>Retailer</th>
                <th>Set</th>
                <th>Product</th>
                <th>Discount</th>
                <th>Price</th>
                <th></th>
            </tr>
            </thead>
            <tbody>
            @forelse ($events as $event)
                <tr>
                    <td class="muted">{{ $event->detected_at?->format('M j, H:i') }}</td>
                    <td><span class="pill {{ str_contains($event->event, 'ended') || str_contains($event->event, 'decreased') ? 'draft' : 'sent' }}">{{ $event->event }}</span></td>
                    <td>{{ $event->retailer }}</td>
                    <td><code>{{ $event->set_number ?: '—' }}</code></td>
                    <td>{{ \Illuminate\Support\Str::limit($event->product_name, 50) }}</td>
                    <td>
                        @if ($event->previous_discount !== null)
                            {{ $event->previous_discount }}% →
                        @endif
                        <strong>{{ $event->discount }}%</strong>
                        @if ($event->discountAmount())
                            @php
                                $cur = strtoupper((string) ($event->currency ?: 'GBP'));
                                $sym = match ($cur) { 'USD' => '$', 'GBP' => '£', 'EUR' => '€', default => $cur.' ' };
                            @endphp
                            <span class="muted">({{ $sym }}{{ number_format($event->discountAmount(), 2) }} off)</span>
                        @endif
                    </td>
                    <td>
                        @if ($event->search_price !== null)
                            {{ number_format((float) $event->search_price, 2) }}
                        @else
                            —
                        @endif
                    </td>
                    <td style="white-space:nowrap">
                        <a class="btn email" href="{{ route('deals.events.email', $event) }}">Email users</a>
                        @if ($event->url)
                            <a class="btn" href="{{ $event->url }}" target="_blank" rel="noopener">Open</a>
                        @endif
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="8" class="muted">
                        No events yet. Events appear after <code>deals:fetch</code> sees a price/discount change
                        (or a first-seen product already on sale).
                    </td>
                </tr>
            @endforelse
            </tbody>
        </table>

        @if ($events->hasPages())
            <div style="margin-top:1rem">{{ $events->links('vendor.pagination.simple-desk') }}</div>
        @endif
    </div>
@endsection
