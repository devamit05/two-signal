@extends('layouts.app')

@section('title', 'Templates')

@section('content')
    <h1>Templates</h1>
    <p class="lede">Reusable push and email copy. Email templates send as HTML via Resend and can include a YouTube thumbnail embed.</p>

    <div class="panel" style="overflow-x:auto">
        <table>
            <thead>
            <tr>
                <th>Name</th>
                <th>Channel</th>
                <th>Preview</th>
                <th></th>
            </tr>
            </thead>
            <tbody>
            @forelse($templates as $t)
                <tr>
                    <td>{{ $t->name }}</td>
                    <td><span class="pill {{ $t->channel }}">{{ $t->channel }}</span></td>
                    <td class="muted">
                        {{ $t->heading ?: $t->subject }} — {{ \Illuminate\Support\Str::limit($t->body, 60) }}
                        @if($t->youtube_url)
                            <div class="hint" style="margin:0.25rem 0 0">YouTube embed</div>
                        @endif
                    </td>
                    <td>
                        <div class="actions" style="margin:0">
                            <a class="btn" href="{{ route('templates.edit', $t) }}">Amend</a>
                            <a class="btn" href="{{ route('templates.edit', $t) }}#message-preview-panel">Preview</a>
                            @if($t->channel === 'email')
                                <a class="btn email" href="{{ route('email.create', ['template' => $t->id]) }}">Use</a>
                            @else
                                <a class="btn push" href="{{ route('push.create', ['template' => $t->id]) }}">Use</a>
                            @endif
                            <form method="post" action="{{ route('templates.destroy', $t) }}" onsubmit="return confirm('Delete this template?')">
                                @csrf
                                @method('DELETE')
                                <button class="btn danger" type="submit">Delete</button>
                            </form>
                        </div>
                    </td>
                </tr>
            @empty
                <tr><td colspan="4" class="muted">No templates yet. Check “Save as template” when composing.</td></tr>
            @endforelse
            </tbody>
        </table>
        <div style="margin-top:1rem">{{ $templates->links() }}</div>
    </div>
@endsection
