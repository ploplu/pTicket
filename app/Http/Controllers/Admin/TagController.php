<?php

namespace App\Http\Controllers\Admin;

use App\Models\Tag;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Tags are created by staff while tagging tickets; here admins tidy them up:
 * rename (renaming onto an existing tag merges the two), recolour, delete.
 */
class TagController extends AdminController
{
    public function index(): View
    {
        return view('admin.tags.index', [
            'tags' => Tag::query()->withCount('tickets')->orderBy('slug')->get(),
        ]);
    }

    public function update(Request $request, Tag $tag): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:'.Tag::MAX_LENGTH],
            'color' => ['required', 'integer', 'between:0,'.(Tag::COLORS - 1)],
        ]);

        $name = Tag::clean($data['name']);
        if ($name === '') {
            return back()->withErrors(["tag-{$tag->id}" => __('validation.required', ['attribute' => __('admin.name')])]);
        }

        $other = Tag::where('slug', Tag::slugFor($name))->whereKeyNot($tag->id)->first();

        if ($other) {
            // Same name as another tag: move this tag's tickets over and drop it.
            DB::transaction(function () use ($tag, $other) {
                $ticketIds = $tag->tickets()->pluck('tickets.id')->diff($other->tickets()->pluck('tickets.id'));
                $other->tickets()->attach($ticketIds->mapWithKeys(fn ($id) => [$id => ['created_at' => now()]])->all());
                $tag->delete();
            });
            $this->audit('tag.merged', $other, ['from' => $tag->name]);

            return $this->done('admin.tags.index', __('admin.tags.merged', ['from' => $tag->name, 'into' => $other->name]));
        }

        $old = $tag->name;
        $tag->update(['name' => $name, 'color' => $data['color']]);
        $this->audit('tag.updated', $tag, ['old_name' => $old, 'name' => $tag->name]);

        return $this->done('admin.tags.index', __('admin.saved'));
    }

    public function destroy(Tag $tag): RedirectResponse
    {
        $tag->delete();
        $this->audit('tag.deleted', $tag, ['name' => $tag->name]);

        return $this->done('admin.tags.index', __('admin.tags.deleted', ['name' => $tag->name]));
    }
}
