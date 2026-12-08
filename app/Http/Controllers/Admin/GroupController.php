<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserType;
use App\Models\Group;
use App\Models\Queue;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Groups connect staff to queues: members work in every queue mapped to the
 * group, including its child queues.
 */
class GroupController extends AdminController
{
    public function index(): View
    {
        return view('admin.groups.index', [
            'groups' => Group::with(['users' => fn ($q) => $q->orderBy('name'), 'queues' => fn ($q) => $q->orderBy('name')])->orderBy('name')->get(),
        ]);
    }

    public function create(): View
    {
        return $this->form(new Group);
    }

    public function store(Request $request): RedirectResponse
    {
        $group = DB::transaction(function () use ($request) {
            $group = Group::create($this->validated($request, null));
            $this->sync($group, $request);

            return $group;
        });
        $this->audit('group.created', $group, ['name' => $group->name]);

        return $this->done('admin.groups.index', __('admin.saved'));
    }

    public function edit(Group $group): View
    {
        return $this->form($group->load(['users', 'queues']));
    }

    public function update(Request $request, Group $group): RedirectResponse
    {
        DB::transaction(function () use ($request, $group) {
            $group->update($this->validated($request, $group));
            $this->sync($group, $request);
        });
        $this->audit('group.updated', $group, ['name' => $group->name, 'members' => $group->users()->pluck('users.id')->all(), 'queues' => $group->queues()->pluck('queues.id')->all()]);

        return $this->done('admin.groups.index', __('admin.saved'));
    }

    public function destroy(Group $group): RedirectResponse
    {
        $group->delete();
        $this->audit('group.deleted', $group, ['name' => $group->name]);

        return $this->done('admin.groups.index', __('admin.deleted'));
    }

    private function form(Group $group): View
    {
        return view('admin.groups.form', [
            'group' => $group,
            'staff' => User::whereIn('type', [UserType::Admin, UserType::Operator])->orderBy('name')->get(),
            'queues' => Queue::tree(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?Group $group): array
    {
        $staffIds = User::whereIn('type', [UserType::Admin, UserType::Operator])->pluck('id')->all();

        $request->validate([
            'members' => ['array'],
            'members.*' => ['integer', Rule::in($staffIds)],
            'queues' => ['array'],
            'queues.*' => ['integer', 'exists:queues,id'],
            'alerts' => ['array'],
            'alerts.*' => ['integer'],
        ]);

        return $request->validate([
            'name' => ['required', 'string', 'max:80', Rule::unique('groups', 'name')->ignore($group)],
            'icon' => ['nullable', 'string', 'max:8'],
        ]);
    }

    private function sync(Group $group, Request $request): void
    {
        $alerts = array_map('intval', (array) $request->input('alerts', []));

        $group->users()->sync(array_map('intval', (array) $request->input('members', [])));
        $group->queues()->sync(collect((array) $request->input('queues', []))
            ->mapWithKeys(fn ($id) => [(int) $id => ['receives_alerts' => in_array((int) $id, $alerts, true)]])
            ->all());
    }
}
