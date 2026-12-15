<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Messaging') · {{ config('app.name', 'Twosignal') }}</title>
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('favicon-32x32.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">
    <style>
        :root {
            --bg: #f5f5f7;
            --bg-2: #ececec;
            --ink: #1d1d1f;
            --muted: #6e6e73;
            --line: rgba(0, 0, 0, 0.08);
            --panel: #ffffff;
            --accent: #0071e3;
            --accent-hover: #0077ed;
            --accent-soft: #e8f1fc;
            --warn: #b25000;
            --warn-soft: #fff3e0;
            --danger: #ff3b30;
            --danger-soft: #ffebe9;
            --push: #0071e3;
            --email: #bf5af2;
            --radius: 16px;
            --shadow: 0 1px 2px rgba(0, 0, 0, 0.04), 0 8px 24px rgba(0, 0, 0, 0.04);
            --font: Arial, Helvetica, sans-serif;
            --display: Arial, Helvetica, sans-serif;
        }
        * { box-sizing: border-box; }
        html { -webkit-font-smoothing: antialiased; -moz-osx-font-smoothing: grayscale; }
        body {
            margin: 0;
            font-family: var(--font);
            color: var(--ink);
            background: var(--bg);
            min-height: 100vh;
            letter-spacing: -0.01em;
        }
        a { color: var(--accent); text-decoration: none; }
        a:hover { text-decoration: underline; text-underline-offset: 2px; }
        .shell { display: grid; grid-template-columns: 248px 1fr; min-height: 100vh; }
        @media (max-width: 860px) {
            .shell { grid-template-columns: 1fr; }
            .sidebar { position: sticky; top: 0; z-index: 20; }
        }
        .sidebar {
            background: rgba(246, 246, 248, 0.92);
            color: var(--ink);
            padding: 1.4rem 0.9rem 1.1rem;
            border-right: 1px solid var(--line);
            display: flex;
            flex-direction: column;
            backdrop-filter: saturate(180%) blur(20px);
            -webkit-backdrop-filter: saturate(180%) blur(20px);
        }
        .brand {
            display: block;
            margin: 0 0 0.2rem;
            padding: 0.1rem 0.7rem 0;
            text-decoration: none;
        }
        .brand:hover { text-decoration: none; }
        .brand-logo {
            display: block;
            height: 34px;
            width: auto;
            max-width: 100%;
        }
        .brand-sub {
            color: var(--muted);
            font-size: 0.78rem;
            margin: 0 0 1.35rem;
            padding: 0 0.7rem;
            font-weight: 400;
        }
        .nav a {
            display: block;
            color: var(--ink);
            padding: 0.5rem 0.75rem;
            border-radius: 10px;
            margin-bottom: 0.12rem;
            text-decoration: none;
            font-weight: 400;
            font-size: 0.92rem;
            transition: background-color 0.15s ease, color 0.15s ease;
        }
        .nav a:hover {
            background: rgba(0, 0, 0, 0.045);
            text-decoration: none;
        }
        .nav a.active {
            background: var(--accent);
            color: #fff;
            font-weight: 500;
        }
        .nav-section { margin: 0.15rem 0 0.35rem; }
        .nav-sub {
            margin: 0.08rem 0 0.2rem;
            padding-left: 0.55rem;
        }
        .nav-sub a {
            font-size: 0.86rem;
            padding: 0.38rem 0.75rem;
            color: var(--muted);
        }
        .nav-sub a.active { color: #fff; }
        .nav { flex: 1; }
        .nav-version {
            color: var(--muted);
            font-size: 0.72rem;
            margin: 0.85rem 0 0;
            padding: 0 0.75rem;
        }
        .sidebar-foot {
            margin-top: 1.25rem;
            padding-top: 0.9rem;
            border-top: 1px solid var(--line);
        }
        .sidebar-user {
            margin: 0 0 0.35rem;
            font-size: 0.8rem;
            color: var(--muted);
            padding: 0 0.75rem;
        }
        .logout-btn {
            display: block;
            width: 100%;
            text-align: left;
            background: transparent;
            border: 0;
            color: var(--ink);
            padding: 0.5rem 0.75rem;
            border-radius: 10px;
            font: inherit;
            font-weight: 400;
            font-size: 0.92rem;
            cursor: pointer;
        }
        .logout-btn:hover {
            background: rgba(0, 0, 0, 0.045);
        }
        .main { padding: 2.25rem 2rem 4rem; max-width: 1120px; }
        h1 {
            font-family: var(--display);
            font-size: clamp(2rem, 3.4vw, 2.6rem);
            font-weight: 600;
            letter-spacing: -0.045em;
            margin: 0 0 0.4rem;
            line-height: 1.12;
        }
        .lede { color: var(--muted); margin: 0 0 1.5rem; max-width: 38rem; font-size: 1.05rem; line-height: 1.45; }
        .flash {
            padding: 0.85rem 1.05rem;
            border-radius: 12px;
            margin-bottom: 1rem;
            font-size: 0.92rem;
        }
        .flash.ok { background: var(--accent-soft); color: #004a99; }
        .flash.err { background: var(--danger-soft); color: #c41e16; }
        .stats {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 0.85rem;
            margin-bottom: 1.5rem;
        }
        @media (max-width: 720px) { .stats { grid-template-columns: repeat(2, 1fr); } }
        .stat {
            background: var(--panel);
            border: 1px solid var(--line);
            border-radius: var(--radius);
            padding: 1.15rem 1.2rem;
            box-shadow: var(--shadow);
        }
        .stat .label { font-size: 0.78rem; letter-spacing: -0.01em; color: var(--muted); font-weight: 500; }
        .stat .value {
            font-family: var(--display);
            font-size: 1.9rem;
            font-weight: 600;
            letter-spacing: -0.045em;
            margin-top: 0.35rem;
            line-height: 1.1;
        }
        .panel {
            background: var(--panel);
            border: 1px solid var(--line);
            border-radius: var(--radius);
            padding: 1.25rem 1.3rem;
            box-shadow: var(--shadow);
            margin-bottom: 1.15rem;
        }
        .panel h2 {
            font-family: var(--display);
            font-size: 1.05rem;
            font-weight: 600;
            letter-spacing: -0.025em;
            text-transform: none;
            color: var(--ink);
            margin: 0 0 0.95rem;
        }
        .grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; }
        @media (max-width: 800px) { .grid-2 { grid-template-columns: 1fr; } }
        .actions { display: flex; flex-wrap: wrap; gap: 0.55rem; margin-bottom: 1.35rem; }
        .btn {
            display: inline-flex;
            align-items: center;
            gap: 0.35rem;
            border: 1px solid var(--line);
            background: var(--panel);
            color: var(--ink);
            padding: 0.58rem 1rem;
            border-radius: 980px;
            font-weight: 500;
            font-size: 0.9rem;
            cursor: pointer;
            text-decoration: none;
            transition: background-color 0.15s ease, border-color 0.15s ease, color 0.15s ease, box-shadow 0.15s ease;
        }
        .btn:hover { text-decoration: none; background: #fafafa; }
        .btn.primary { background: var(--accent); border-color: transparent; color: #fff; }
        .btn.primary:hover { background: var(--accent-hover); }
        .btn.danger { background: var(--danger-soft); border-color: transparent; color: #c41e16; }
        .btn.push { background: var(--accent-soft); border-color: transparent; color: var(--push); }
        .btn.email { background: #f6e9ff; border-color: transparent; color: #7d2db5; }
        .btn:disabled { opacity: 0.5; cursor: not-allowed; }
        table { width: 100%; border-collapse: collapse; font-size: 0.9rem; }
        th, td { text-align: left; padding: 0.78rem 0.5rem; border-bottom: 1px solid var(--line); vertical-align: top; }
        th { font-size: 0.75rem; font-weight: 500; letter-spacing: -0.01em; color: var(--muted); text-transform: none; }
        .pill {
            display: inline-block;
            font-size: 0.72rem;
            font-weight: 600;
            padding: 0.18rem 0.5rem;
            border-radius: 999px;
            letter-spacing: 0.01em;
        }
        .pill.push { background: var(--accent-soft); color: var(--push); }
        .pill.email { background: #f6e9ff; color: #7d2db5; }
        .pill.sent, .pill.scheduled { background: #e4f8ea; color: #248a3d; }
        .pill.failed, .pill.cancelled { background: var(--danger-soft); color: #c41e16; }
        .pill.queued, .pill.draft { background: var(--warn-soft); color: var(--warn); }
        label { display: block; font-size: 0.82rem; font-weight: 500; margin-bottom: 0.35rem; }
        .field { margin-bottom: 1rem; }
        .hint { color: var(--muted); font-size: 0.8rem; margin-top: 0.3rem; }
        input[type=text], input[type=email], input[type=password], input[type=url], input[type=datetime-local], select, textarea {
            width: 100%;
            border: 1px solid rgba(0, 0, 0, 0.12);
            background: #fff;
            border-radius: 12px;
            padding: 0.72rem 0.85rem;
            font: inherit;
            color: var(--ink);
            transition: border-color 0.15s ease, box-shadow 0.15s ease;
        }
        input[type=text]:focus, input[type=email]:focus, input[type=password]:focus, input[type=url]:focus, input[type=datetime-local]:focus, select:focus, textarea:focus {
            outline: none;
            border-color: var(--accent);
            box-shadow: 0 0 0 4px rgba(0, 113, 227, 0.16);
        }
        textarea { min-height: 140px; resize: vertical; }
        .errors { background: var(--danger-soft); color: #c41e16; padding: 0.85rem 1rem; border-radius: 12px; margin-bottom: 1rem; }
        .errors ul { margin: 0; padding-left: 1.1rem; }
        .muted { color: var(--muted); }
        code { font-size: 0.85em; background: var(--bg-2); padding: 0.12rem 0.38rem; border-radius: 6px; }
        pre {
            background: #1d1d1f;
            color: #f5f5f7;
            padding: 1rem 1.1rem;
            border-radius: 14px;
            overflow: auto;
            font-size: 0.8rem;
        }
    </style>
</head>
<body>
<div class="shell">
    <aside class="sidebar">
        <a href="{{ route('dashboard') }}" class="brand">
            <img src="{{ asset('images/logo.png') }}" alt="Twosignal" class="brand-logo">
        </a>
        <p class="brand-sub">Push &amp; email desk</p>
        <nav class="nav">
            <a href="{{ route('dashboard') }}" class="{{ request()->routeIs('dashboard') ? 'active' : '' }}">Overview</a>
            <a href="{{ route('users.index') }}" class="{{ request()->routeIs('users.*') ? 'active' : '' }}">Users</a>
            <a href="{{ route('segments.index') }}" class="{{ request()->routeIs('segments.*') ? 'active' : '' }}">Segments</a>
            <a href="{{ route('dynamic-values.index') }}" class="{{ request()->routeIs('dynamic-values.*') ? 'active' : '' }}">Dynamic values</a>
            <a href="{{ route('push.create') }}" class="{{ request()->routeIs('push.*') ? 'active' : '' }}">Compose push</a>
            <a href="{{ route('email.create') }}" class="{{ request()->routeIs('email.*') ? 'active' : '' }}">Compose email</a>
            <div class="nav-section">
                <a href="{{ route('journeys.index') }}" class="{{ request()->routeIs('journeys.*') ? 'active' : '' }}">Journeys</a>
                <div class="nav-sub">
                    <a href="{{ route('points-events.index') }}" class="{{ request()->routeIs('points-events.*') ? 'active' : '' }}">Points queue</a>
                    @if (\Illuminate\Support\Facades\Route::has('deals.index'))
                        <a href="{{ route('deals.index') }}" class="{{ request()->routeIs('deals.*') ? 'active' : '' }}">Deals</a>
                    @endif
                </div>
            </div>
            <a href="{{ route('history.index') }}" class="{{ request()->routeIs('history.*') ? 'active' : '' }}">Send history</a>
            <a href="{{ route('templates.index') }}" class="{{ request()->routeIs('templates.*') ? 'active' : '' }}">Templates</a>
            <a href="{{ route('media.index') }}" class="{{ request()->routeIs('media.*') ? 'active' : '' }}">Media</a>
            <a href="{{ route('error-logs.index') }}" class="{{ request()->routeIs('error-logs.*') ? 'active' : '' }}">Error logs</a>
            <a href="{{ route('management.index') }}" class="{{ request()->routeIs('management.*') ? 'active' : '' }}">Management</a>
            @if (\Illuminate\Support\Facades\Route::has('admins.index'))
                <a href="{{ route('admins.index') }}" class="{{ request()->routeIs('admins.*') ? 'active' : '' }}">Admins</a>
            @endif
        </nav>
        <p class="nav-version">Version {{ config('app.desk_version') }}</p>
        <div class="sidebar-foot">
            <p class="sidebar-user">
                @if (\Illuminate\Support\Facades\Route::has('admins.index'))
                    <a href="{{ route('admins.index') }}#password" style="color:inherit;text-decoration:none">{{ auth()->user()->name }}</a>
                @else
                    {{ auth()->user()->name }}
                @endif
            </p>
            <form method="post" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="logout-btn">Sign out</button>
            </form>
        </div>
    </aside>
    <main class="main">
        @if(session('success'))
            <div class="flash ok">{{ session('success') }}</div>
        @endif
        @if(session('error'))
            <div class="flash err">{{ session('error') }}</div>
        @endif
        @yield('content')
    </main>
</div>
@stack('styles')
@stack('scripts')
</body>
</html>
