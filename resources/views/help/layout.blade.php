@extends('layouts.base')

@section('container-class', 'container-wide')

{{-- The documentation's chapters instead of the ticket filters. --}}
@section('sidebar')
    <nav aria-label="{{ __('help.title') }}">
        <a class="nav-item" href="{{ route('home') }}"><span class="nav-icon" aria-hidden="true">←</span><span class="nav-label">{{ __('admin.menu.back') }}</span></a>
        @foreach ($navigation as $group => $pages)
            <div class="nav-heading">{{ __('help.groups.'.$group) }}</div>
            @foreach ($pages as $page)
                <a @class(['nav-item', 'help-nav-item', 'active' => $current === $page['path']]) href="{{ route('help.show', ['path' => $page['path']]) }}" @if ($current === $page['path']) aria-current="page" @endif>
                    <span class="nav-label">{{ $page['title'] }}</span>
                </a>
            @endforeach
        @endforeach
    </nav>
@endsection

@section('content')
    <form class="toolbar help-search" method="GET" action="{{ route('help.index') }}" role="search">
        <label class="sr-only" for="help-q">{{ __('help.search') }}</label>
        <input type="search" id="help-q" name="q" value="{{ $query }}" placeholder="{{ __('help.search') }}" class="toolbar-search">
        <button class="btn btn-secondary" type="submit">{{ __('help.search_button') }}</button>
    </form>

    @yield('help')
@endsection
