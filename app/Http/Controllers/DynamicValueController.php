<?php

namespace App\Http\Controllers;

use App\Models\DynamicValue;
use App\Support\DynamicValueCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class DynamicValueController extends Controller
{
    public function index(): View
    {
        $tableMissing = ! DynamicValueCatalog::tableReady();
        $values = DynamicValueCatalog::allOrdered();
        $suggestions = DynamicValueCatalog::sourceSuggestions();

        return view('dynamic-values.index', compact('values', 'suggestions', 'tableMissing'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        DynamicValue::query()->create([
            'label' => $data['label'],
            'key' => DynamicValueCatalog::normalizeKey($data['key']),
            'source' => DynamicValueCatalog::normalizeSource($data['source']),
            'sort_order' => $data['sort_order'] ?? ((int) DynamicValue::query()->max('sort_order') + 10),
            'is_active' => $request->boolean('is_active', true),
        ]);

        return redirect()
            ->route('dynamic-values.index')
            ->with('success', 'Dynamic value “'.$data['label'].'” added.');
    }

    public function update(Request $request, DynamicValue $dynamicValue): RedirectResponse
    {
        $data = $this->validated($request, $dynamicValue);

        $dynamicValue->update([
            'label' => $data['label'],
            'key' => DynamicValueCatalog::normalizeKey($data['key']),
            'source' => DynamicValueCatalog::normalizeSource($data['source']),
            'sort_order' => $data['sort_order'] ?? $dynamicValue->sort_order,
            'is_active' => $request->boolean('is_active'),
        ]);

        return redirect()
            ->route('dynamic-values.index')
            ->with('success', 'Dynamic value “'.$data['label'].'” updated.');
    }

    public function destroy(DynamicValue $dynamicValue): RedirectResponse
    {
        $label = $dynamicValue->label;
        $dynamicValue->delete();

        return redirect()
            ->route('dynamic-values.index')
            ->with('success', 'Dynamic value “'.$label.'” removed.');
    }

    /**
     * @return array{label: string, key: string, source: string, sort_order?: int}
     */
    protected function validated(Request $request, ?DynamicValue $existing = null): array
    {
        return $request->validate([
            'label' => ['required', 'string', 'max:120'],
            'key' => [
                'required',
                'string',
                'max:80',
                'regex:/^[A-Za-z][A-Za-z0-9_]*$/',
                Rule::unique('dynamic_values', 'key')->ignore($existing?->id),
            ],
            'source' => ['required', 'string', 'max:255'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'is_active' => ['nullable', 'boolean'],
        ]);
    }
}
