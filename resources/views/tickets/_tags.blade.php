{{-- Tag chips; each links to the ticket list filtered by that tag. Expects $tags; optional $query (extra list parameters). --}}
@foreach ($tags as $tag)
    <a class="tag tag-c{{ $tag->color % \App\Models\Tag::COLORS }}"
       href="{{ route('tickets.index', ($query ?? ['filter' => 'all', 'state' => 'all']) + ['tag' => $tag->slug]) }}"
       title="{{ __('tickets.tag_filter', ['tag' => $tag->name]) }}">{{ $tag->name }}</a>
@endforeach
