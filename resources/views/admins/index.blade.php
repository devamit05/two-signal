@extends('layouts.app')

@section('title', 'Admins')

@section('content')
    <h1>Admins</h1>
    <p class="lede">Manage who can sign in to Twosignal, and update your own password.</p>

    @if ($errors->any())
        <div class="errors">
            <ul>
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="grid-2">
        <div class="panel">
            <h2>Add admin</h2>
            <form method="post" action="{{ route('admins.store') }}">
                @csrf
                <div class="field">
                    <label for="name">Name</label>
                    <input id="name" type="text" name="name" value="{{ old('name') }}" required autocomplete="name">
                </div>
                <div class="field">
                    <label for="email">Email</label>
                    <input id="email" type="email" name="email" value="{{ old('email') }}" required autocomplete="off">
                </div>
                <div class="field">
                    <label for="password">Password</label>
                    <input id="password" type="password" name="password" required autocomplete="new-password">
                </div>
                <div class="field">
                    <label for="password_confirmation">Confirm password</label>
                    <input id="password_confirmation" type="password" name="password_confirmation" required autocomplete="new-password">
                </div>
                <button class="btn primary" type="submit">Create admin</button>
            </form>
        </div>

        <div class="panel" id="password">
            <h2>Change your password</h2>
            <form method="post" action="{{ route('admins.password') }}">
                @csrf
                @method('PUT')
                <div class="field">
                    <label for="current_password">Current password</label>
                    <input id="current_password" type="password" name="current_password" required autocomplete="current-password">
                </div>
                <div class="field">
                    <label for="new_password">New password</label>
                    <input id="new_password" type="password" name="password" required autocomplete="new-password">
                </div>
                <div class="field">
                    <label for="new_password_confirmation">Confirm new password</label>
                    <input id="new_password_confirmation" type="password" name="password_confirmation" required autocomplete="new-password">
                </div>
                <button class="btn primary" type="submit">Update password</button>
            </form>
        </div>
    </div>

    <div class="panel">
        <h2>Admin accounts</h2>
        @if ($admins->isEmpty())
            <p class="muted" style="margin:0">No admins yet.</p>
        @else
            <table>
                <thead>
                <tr>
                    <th>Name</th>
                    <th>Email</th>
                    <th>Created</th>
                    <th></th>
                </tr>
                </thead>
                <tbody>
                @foreach ($admins as $admin)
                    <tr>
                        <td>
                            {{ $admin->name }}
                            @if ($admin->is(auth()->user()))
                                <span class="pill sent" style="margin-left:0.35rem">You</span>
                            @endif
                        </td>
                        <td>{{ $admin->email }}</td>
                        <td class="muted">{{ $admin->created_at?->format('M j, Y') }}</td>
                        <td>
                            @if (! $admin->is(auth()->user()))
                                <form method="post" action="{{ route('admins.destroy', $admin) }}" onsubmit="return confirm('Remove admin {{ $admin->name }}?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn danger" style="padding:0.35rem 0.7rem;font-size:0.8rem">Remove</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </div>
@endsection
