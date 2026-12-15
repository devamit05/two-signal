<?php

namespace App\Http\Controllers;

use App\Models\MessageTemplate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TemplateController extends Controller
{
    public function index(): View
    {
        $templates = MessageTemplate::query()->latest()->paginate(30);

        return view('templates.index', compact('templates'));
    }

    public function edit(MessageTemplate $template): View
    {
        return view('templates.edit', compact('template'));
    }

    public function update(Request $request, MessageTemplate $template): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'channel' => ['required', 'in:email,push'],
            'subject' => ['nullable', 'string', 'max:255'],
            'heading' => ['nullable', 'string', 'max:255'],
            'body' => ['required', 'string'],
            'url' => ['nullable', 'string', 'max:2048'],
            'image_url' => ['nullable', 'string', 'max:2048'],
            'youtube_url' => ['nullable', 'string', 'max:2048'],
        ]);

        $template->update($data);

        return redirect()
            ->route('templates.index')
            ->with('success', 'Updated template “'.$template->name.'”.');
    }

    public function destroy(MessageTemplate $template): RedirectResponse
    {
        $template->delete();

        return back()->with('success', 'Template deleted.');
    }
}
