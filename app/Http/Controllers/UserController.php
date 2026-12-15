<?php

namespace App\Http\Controllers;

use App\Models\AppUser;
use App\Support\ChannelReadiness;
use Illuminate\Http\Request;
use Illuminate\View\View;

class UserController extends Controller
{
    public function index(Request $request): View
    {
        $filters = [
            'q' => $request->string('q')->toString(),
            'subscriber' => $request->string('subscriber')->toString(),
            'platform' => $request->string('platform')->toString(),
            'theme' => $request->string('theme')->toString(),
        ];

        $users = AppUser::query()
            ->search($filters['q'] ?: null)
            ->when($filters['subscriber'] === 'yes', fn ($q) => $q->subscribers())
            ->when($filters['subscriber'] === 'no', fn ($q) => $q->nonSubscribers())
            ->when(in_array($filters['platform'], ['ios', 'android'], true), fn ($q) => $q->platform($filters['platform']))
            ->when($filters['theme'] !== '', fn ($q) => $q->where('favourite_theme', $filters['theme']))
            ->orderByDesc('last_seen')
            ->paginate(30)
            ->withQueryString();

        $themes = AppUser::query()
            ->whereNotNull('favourite_theme')
            ->where('favourite_theme', '!=', '')
            ->distinct()
            ->orderBy('favourite_theme')
            ->pluck('favourite_theme');

        $stats = [
            'total' => AppUser::query()->count(),
            'subscribers' => AppUser::query()->subscribers()->count(),
            'ios' => AppUser::query()->platform('ios')->count(),
            'android' => AppUser::query()->platform('android')->count(),
        ];

        return view('users.index', [
            'users' => $users,
            'filters' => $filters,
            'themes' => $themes,
            'stats' => $stats,
            'channelReadiness' => ChannelReadiness::forPeople($users),
        ]);
    }

    public function show(AppUser $user): View
    {
        return view('users.show', [
            'user' => $user,
            'channelReadiness' => ChannelReadiness::forPeople([$user]),
        ]);
    }
}
