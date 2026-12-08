@extends('help.layout')

@section('title', __('help.title'))

@section('help')
    <h1>{{ trans_choice('help.results', count($results), ['count' => count($results), 'query' => $query]) }}</h1>

    @forelse ($results as $result)
        <a class="card help-result" href="{{ route('help.show', ['path' => $result['path']]).($result['anchor'] ? '#'.$result['anchor'] : '') }}">
            <strong>{{ $result['title'] }}</strong>@if ($result['section']) <span class="muted">› {{ $result['section'] }}</span>@endif
            <span class="help-snippet small muted">{{ \App\Support\Documentation::highlight($result['snippet'], $query) }}</span>
        </a>
    @empty
        <p class="muted">{{ __('help.search_hint') }}</p>
    @endforelse
@endsection
