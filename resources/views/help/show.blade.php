@extends('help.layout')

@section('title', $page['title'])

@section('help')
    @if (count($page['toc']) >= 3)
        <details class="card help-toc">
            <summary>{{ __('help.on_this_page') }}</summary>
            <ul class="plain-list">
                @foreach ($page['toc'] as $entry)
                    <li><a href="#{{ $entry['id'] }}">{{ $entry['text'] }}</a></li>
                @endforeach
            </ul>
        </details>
    @endif

    {{-- Rendered from the Markdown files in docs/ (raw HTML in them is escaped). --}}
    <article class="card doc">
        {!! $page['html'] !!}
    </article>
@endsection
