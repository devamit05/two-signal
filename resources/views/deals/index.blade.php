@extends('layouts.app')

@section('title', 'Deals')

@section('content')
    <p class="hint" style="margin:0 0 0.45rem"><a href="{{ route('journeys.index') }}">Journeys</a></p>
    <h1>Deals</h1>
    <p class="lede">
        Retailer prices for Lego, John Lewis, and Zavvi. Only real markdowns count as discounts
        (size price ranges are ignored). Events are created when
        <code>php artisan deals:fetch</code> detects a new or changed discount.
    </p>

    <div class="stats">
        <div class="stat"><div class="label">Products</div><div class="value">{{ number_format($stats['total']) }}</div></div>
        <div class="stat"><div class="label">On sale</div><div class="value">{{ number_format($stats['on_sale']) }}</div></div>
        <div class="stat"><div class="label">Events</div><div class="value">{{ number_format($stats['events']) }}</div></div>
        <div class="stat"><div class="label">Events (24h)</div><div class="value">{{ number_format($stats['events_24h']) }}</div></div>
    </div>

    <div class="actions">
        <a class="btn primary" href="{{ route('deals.events') }}">Price-change events</a>
    </div>

    <div class="panel">
        <h2>Retailers</h2>
        @if ($retailers->isEmpty())
            <p class="muted" style="margin:0">No retailers seeded. Run <code>php artisan db:seed --class=DealRetailerSeeder</code> then <code>php artisan deals:fetch</code>.</p>
        @else
            <table>
                <thead>
                <tr>
                    <th>Retailer</th>
                    <th>API ID</th>
                    <th>Last fetched</th>
                    <th>Products</th>
                </tr>
                </thead>
                <tbody>
                @foreach ($retailers as $retailer)
                    <tr>
                        <td>{{ $retailer->name }}</td>
                        <td><code>{{ $retailer->api_id }}</code></td>
                        <td class="muted">{{ $retailer->last_fetched_at?->diffForHumans() ?? 'Never' }}</td>
                        <td>{{ number_format($countsByApi[$retailer->api_id] ?? 0) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </div>

    <form method="get" class="panel">
        <div class="grid-2">
            <div class="field">
                <label for="q">Search</label>
                <input id="q" type="text" name="q" value="{{ $filters['q'] }}" placeholder="Name, set number, product id">
            </div>
            <div class="field">
                <label for="set_number">Set number</label>
                <input id="set_number" type="text" name="set_number" value="{{ $filters['set_number'] }}" placeholder="75313">
            </div>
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
                <label for="on_sale">On sale</label>
                <select id="on_sale" name="on_sale">
                    <option value="" @selected($filters['on_sale'] === '')>Any</option>
                    <option value="yes" @selected($filters['on_sale'] === 'yes')>Yes</option>
                    <option value="no" @selected($filters['on_sale'] === 'no')>No</option>
                </select>
            </div>
            <div class="field">
                <label for="min_discount">Min discount %</label>
                <input id="min_discount" type="number" name="min_discount" min="0" max="100" value="{{ $filters['min_discount'] ?: '' }}" placeholder="30">
            </div>
            <div class="field">
                <label for="in_stock">In stock</label>
                <select id="in_stock" name="in_stock">
                    <option value="" @selected($filters['in_stock'] === '')>Any</option>
                    <option value="yes" @selected($filters['in_stock'] === 'yes')>Yes</option>
                    <option value="no" @selected($filters['in_stock'] === 'no')>No</option>
                </select>
            </div>
        </div>
        <button class="btn primary" type="submit">Filter</button>
        <a class="btn" href="{{ route('deals.index') }}">Reset</a>
    </form>

    <div class="panel" style="overflow-x:auto">
        <h2>Products</h2>
        <table>
            <thead>
            <tr>
                <th>Set</th>
                <th>Product</th>
                <th>Retailer</th>
                <th>Price</th>
                <th>Was</th>
                <th>Discount</th>
                <th>Stock</th>
                <th></th>
            </tr>
            </thead>
            <tbody>
            @forelse ($deals as $deal)
                <tr>
                    <td><code>{{ $deal->set_number ?: '—' }}</code></td>
                    <td>{{ \Illuminate\Support\Str::limit($deal->product_name, 60) }}</td>
                    <td>{{ $deal->retailer }}</td>
                    <td>
                        @if ($deal->search_price !== null)
                            @php
                                $cur = strtoupper((string) ($deal->currency ?: 'GBP'));
                                $sym = match ($cur) { 'USD' => '$', 'GBP' => '£', 'EUR' => '€', default => $cur.' ' };
                            @endphp
                            {{ $sym }}{{ number_format((float) $deal->search_price, 2) }}
                            <span class="muted">{{ $cur }}</span>
                        @else
                            —
                        @endif
                    </td>
                    <td class="muted">
                        @if ($deal->original_price !== null)
                            {{ number_format((float) $deal->original_price, 2) }}
                        @else
                            —
                        @endif
                    </td>
                    <td>
                        @if ($deal->discount > 0)
                            <span class="pill sent">{{ $deal->discount }}%</span>
                        @else
                            <span class="muted">0%</span>
                        @endif
                    </td>
                    <td>{{ $deal->in_stock ? 'Yes' : 'No' }}</td>
                    <td>
                        @if ($deal->url)
                            <a class="btn" href="{{ $deal->url }}" target="_blank" rel="noopener">Open</a>
                        @endif
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="8" class="muted">
                        No deals yet. On the server run
                        <code>php artisan deals:fetch</code>
                        (after seeding retailers and setting Impact/Awin keys).
                    </td>
                </tr>
            @endforelse
            </tbody>
        </table>

        @if ($deals->hasPages())
            <div style="margin-top:1rem">{{ $deals->links('vendor.pagination.simple-desk') }}</div>
        @endif
    </div>
@endsection
