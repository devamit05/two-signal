<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Admin login · {{ config('app.name', 'Twosignal') }}</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('favicon-32x32.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">
    <style>
        :root {
            --bg: #f5f5f7;
            --ink: #1d1d1f;
            --muted: #6e6e73;
            --line: rgba(0, 0, 0, 0.08);
            --panel: #ffffff;
            --accent: #0071e3;
            --accent-hover: #0077ed;
            --danger: #ff3b30;
            --danger-soft: #ffebe9;
            --radius: 18px;
            --font: Arial, Helvetica, sans-serif;
            --display: Arial, Helvetica, sans-serif;
        }
        * { box-sizing: border-box; }
        html { -webkit-font-smoothing: antialiased; -moz-osx-font-smoothing: grayscale; }
        body {
            margin: 0;
            min-height: 100vh;
            display: grid;
            place-items: center;
            padding: 1.5rem;
            font-family: var(--font);
            color: var(--ink);
            background: var(--bg);
            letter-spacing: -0.01em;
        }
        .card {
            width: 100%;
            max-width: 400px;
            background: var(--panel);
            border: 1px solid var(--line);
            border-radius: var(--radius);
            padding: 2.1rem 1.75rem 1.75rem;
            box-shadow: 0 1px 2px rgba(0, 0, 0, 0.04), 0 16px 40px rgba(0, 0, 0, 0.06);
        }
        .brand-logo {
            display: block;
            height: 44px;
            width: auto;
            max-width: 100%;
            margin: 0 0 0.85rem;
        }
        .lede { color: var(--muted); margin: 0 0 1.55rem; font-size: 0.98rem; line-height: 1.45; }
        .field { margin-bottom: 1rem; }
        label { display: block; font-size: 0.82rem; font-weight: 500; margin-bottom: 0.35rem; }
        input[type=email], input[type=password] {
            width: 100%;
            border: 1px solid rgba(0, 0, 0, 0.12);
            background: #fff;
            border-radius: 12px;
            padding: 0.78rem 0.85rem;
            font: inherit;
            color: var(--ink);
        }
        input[type=email]:focus, input[type=password]:focus {
            outline: none;
            border-color: var(--accent);
            box-shadow: 0 0 0 4px rgba(0, 113, 227, 0.16);
        }
        .remember {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            margin-bottom: 1.2rem;
            font-size: 0.88rem;
            color: var(--muted);
        }
        .remember input { width: auto; }
        .btn {
            display: inline-flex;
            width: 100%;
            justify-content: center;
            border: 0;
            background: var(--accent);
            color: #fff;
            padding: 0.78rem 0.95rem;
            border-radius: 980px;
            font-weight: 500;
            font-size: 0.98rem;
            cursor: pointer;
            font-family: inherit;
        }
        .btn:hover { background: var(--accent-hover); }
        .errors {
            background: var(--danger-soft);
            color: #c41e16;
            padding: 0.85rem 1rem;
            border-radius: 12px;
            margin-bottom: 1rem;
            font-size: 0.9rem;
        }
        .errors ul { margin: 0; padding-left: 1.1rem; }
    </style>
</head>
<body>
    <div class="card">
        <img src="{{ asset('images/logo.png') }}" alt="Twosignal" class="brand-logo">
        <p class="lede">Admin sign-in required to open the desk.</p>

        @if ($errors->any())
            <div class="errors">
                <ul>
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form method="post" action="{{ route('login') }}">
            @csrf
            <div class="field">
                <label for="email">Email</label>
                <input id="email" type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username">
            </div>
            <div class="field">
                <label for="password">Password</label>
                <input id="password" type="password" name="password" required autocomplete="current-password">
            </div>
            <label class="remember">
                <input type="checkbox" name="remember" value="1">
                Remember me
            </label>
            <button type="submit" class="btn">Sign in</button>
        </form>
    </div>
</body>
</html>
