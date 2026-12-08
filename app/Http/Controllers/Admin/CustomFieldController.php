<?php

namespace App\Http\Controllers\Admin;

use App\Models\CustomField;
use App\Models\Queue;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Extra ticket properties: global, or bound to a queue and inherited by its
 * child queues. The key is what the REST API uses in "fields".
 */
class CustomFieldController extends AdminController
{
    public function index(): View
    {
        return view('admin.fields.index', [
            'fields' => CustomField::with('queue')->withCount('values')->orderBy('position')->orderBy('id')->get(),
        ]);
    }

    public function create(): View
    {
        return $this->form(new CustomField(['position' => CustomField::max('position') + 1]));
    }

    public function store(Request $request): RedirectResponse
    {
        $field = CustomField::create($this->validated($request, null));
        $this->audit('field.created', $field, ['key' => $field->key]);

        return $this->done('admin.fields.index', __('admin.saved'));
    }

    public function edit(CustomField $field): View
    {
        return $this->form($field);
    }

    public function update(Request $request, CustomField $field): RedirectResponse
    {
        $field->update($this->validated($request, $field));
        $this->audit('field.updated', $field, ['key' => $field->key]);

        return $this->done('admin.fields.index', __('admin.saved'));
    }

    public function destroy(CustomField $field): RedirectResponse
    {
        $field->delete();
        $this->audit('field.deleted', $field, ['key' => $field->key]);

        return $this->done('admin.fields.index', __('admin.deleted'));
    }

    private function form(CustomField $field): View
    {
        return view('admin.fields.form', ['field' => $field, 'queues' => Queue::tree()]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?CustomField $field): array
    {
        $data = $request->validate([
            'key' => ['required', 'regex:/^[a-z][a-z0-9_]{0,39}$/', Rule::unique('custom_fields', 'key')->ignore($field)],
            'label' => ['required', 'string', 'max:80'],
            'type' => ['required', Rule::in(CustomField::TYPES)],
            'options' => ['nullable', 'required_if:type,select', 'string', 'max:5000'],
            'queue_id' => ['nullable', 'integer', 'exists:queues,id'],
            'required' => ['boolean'],
            'active' => ['boolean'],
            'position' => ['required', 'integer', 'min:0', 'max:9999'],
        ], ['key.regex' => __('admin.fields.key_format')]);

        // One option per line; commas would break the "in:" validation rule.
        $data['options'] = $data['type'] === 'select'
            ? array_values(array_unique(array_filter(array_map(fn ($o) => trim(str_replace(',', '', $o)), preg_split('/\R/', (string) $data['options'])))))
            : null;

        return $data + ['required' => false, 'active' => false];
    }
}
