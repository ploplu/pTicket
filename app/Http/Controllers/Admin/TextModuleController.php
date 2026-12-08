<?php

namespace App\Http\Controllers\Admin;

use App\Models\Queue;
use App\Models\TextModule;
use App\Support\Placeholders;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Canned replies for agents ("text modules"), with placeholders.
 */
class TextModuleController extends AdminController
{
    public function index(): View
    {
        return view('admin.text-modules.index', ['modules' => TextModule::with('queue:id,name')->orderBy('name')->get()]);
    }

    public function create(): View
    {
        return $this->form(new TextModule);
    }

    public function store(Request $request): RedirectResponse
    {
        $module = TextModule::create($this->validated($request, null));
        $this->audit('text_module.created', $module, ['name' => $module->name]);

        return $this->done('admin.text-modules.index', __('admin.saved'));
    }

    public function edit(TextModule $textModule): View
    {
        return $this->form($textModule);
    }

    public function update(Request $request, TextModule $textModule): RedirectResponse
    {
        $textModule->update($this->validated($request, $textModule));
        $this->audit('text_module.updated', $textModule, ['name' => $textModule->name]);

        return $this->done('admin.text-modules.index', __('admin.saved'));
    }

    public function destroy(TextModule $textModule): RedirectResponse
    {
        $textModule->delete();
        $this->audit('text_module.deleted', $textModule, ['name' => $textModule->name]);

        return $this->done('admin.text-modules.index', __('admin.deleted'));
    }

    private function form(TextModule $module): View
    {
        return view('admin.text-modules.form', ['module' => $module, 'queues' => Queue::tree()]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?TextModule $module): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'keyword' => ['required', 'string', 'max:40', 'regex:/^[a-z0-9][a-z0-9_-]*$/i', Rule::unique('text_modules', 'keyword')->ignore($module)],
            'body' => ['required', 'string', 'max:20000'],
            'queue_id' => ['nullable', 'integer', 'exists:queues,id'],
            'active' => ['boolean'],
        ], ['keyword.unique' => __('admin.text_modules.keyword_taken'), 'keyword.regex' => __('admin.text_modules.keyword_format')]);

        if ($unknown = Placeholders::unknown($data['body'])) {
            throw ValidationException::withMessages(['body' => __('admin.templates.unknown_placeholders', ['list' => collect($unknown)->map(fn ($p) => '{{'.$p.'}}')->join(', ')])]);
        }

        return [
            'name' => trim($data['name']),
            'keyword' => strtolower($data['keyword']),
            'body' => str_replace("\r\n", "\n", $data['body']),
            'queue_id' => $data['queue_id'] ?? null,
            'active' => $request->boolean('active'),
        ];
    }
}
