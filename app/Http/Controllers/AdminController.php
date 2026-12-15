<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AdminController extends Controller
{
    public function index(): View
    {
        $admins = User::query()
            ->orderBy('name')
            ->get();

        return view('admins.index', compact('admins'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);

        User::query()->create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => $data['password'],
            'email_verified_at' => now(),
        ]);

        return redirect()
            ->route('admins.index')
            ->with('success', 'Admin “'.$data['name'].'” created.');
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);

        /** @var User $user */
        $user = $request->user();

        if (! Hash::check($data['current_password'], $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => 'Your current password is incorrect.',
            ]);
        }

        $user->update([
            'password' => $data['password'],
        ]);

        return redirect()
            ->route('admins.index')
            ->with('success', 'Your password has been updated.');
    }

    public function destroy(Request $request, User $admin): RedirectResponse
    {
        if ($admin->is($request->user())) {
            return redirect()
                ->route('admins.index')
                ->with('error', 'You cannot delete your own admin account.');
        }

        if (User::query()->count() <= 1) {
            return redirect()
                ->route('admins.index')
                ->with('error', 'At least one admin account is required.');
        }

        $name = $admin->name;
        $admin->delete();

        return redirect()
            ->route('admins.index')
            ->with('success', 'Admin “'.$name.'” removed.');
    }
}
