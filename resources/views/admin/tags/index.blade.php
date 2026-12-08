@extends('admin.layout')

@section('title', __('admin.nav.tags'))

@section('admin')
    <h1>{{ __('admin.nav.tags') }}</h1>
    <p class="muted">{{ __('admin.tags.intro') }}</p>

    @forelse ($tags as $tag)
        <form method="POST" action="{{ route('admin.tags.update', $tag) }}" class="card tag-row">
            @csrf @method('PUT')
            <div class="tag-row-preview">
                <span class="tag tag-c{{ $tag->color % \App\Models\Tag::COLORS }}">{{ $tag->name }}</span>
                <a class="small" href="{{ route('tickets.index', ['filter' => 'all', 'state' => 'all', 'tag' => $tag->slug]) }}">
                    {{ trans_choice('admin.tags.ticket_count', $tag->tickets_count, ['count' => $tag->tickets_count]) }}
                </a>
            </div>
            <label class="sr-only" for="tag-name-{{ $tag->id }}">{{ __('admin.name') }}</label>
            <input type="text" id="tag-name-{{ $tag->id }}" name="name" value="{{ $tag->name }}" maxlength="{{ \App\Models\Tag::MAX_LENGTH }}" required>
            <fieldset class="tag-colors">
                <legend class="sr-only">{{ __('admin.tags.color') }}</legend>
                @for ($c = 0; $c < \App\Models\Tag::COLORS; $c++)
                    <label class="tag-c{{ $c }}" title="{{ __('admin.tags.color') }} {{ $c + 1 }}">
                        <input type="radio" name="color" value="{{ $c }}" class="sr-only" @checked($tag->color % \App\Models\Tag::COLORS === $c)>
                        <span class="tag-swatch"></span>
                        <span class="sr-only">{{ __('admin.tags.color') }} {{ $c + 1 }}</span>
                    </label>
                @endfor
            </fieldset>
            <span class="row-actions">
                <button class="btn btn-secondary btn-sm" type="submit">{{ __('admin.save') }}</button>
                <button class="btn-link danger" type="submit" form="delete-tag-{{ $tag->id }}">{{ __('admin.delete') }}</button>
            </span>
            @error("tag-{$tag->id}")<div class="error">{{ $message }}</div>@enderror
        </form>
        <form method="POST" action="{{ route('admin.tags.destroy', $tag) }}" id="delete-tag-{{ $tag->id }}" class="inline"
              data-confirm="{{ trans_choice('admin.tags.confirm_delete', $tag->tickets_count, ['name' => $tag->name, 'count' => $tag->tickets_count]) }}">
            @csrf @method('DELETE')
        </form>
    @empty
        <div class="card muted">{{ __('admin.tags.none') }}</div>
    @endforelse
@endsection
