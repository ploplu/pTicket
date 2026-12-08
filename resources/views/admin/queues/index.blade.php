@extends('admin.layout')

@section('title', __('admin.nav.queues'))

@section('admin')
    <div class="page-head">
        <h1>{{ __('admin.nav.queues') }}</h1>
        <a class="btn" href="{{ route('admin.queues.create') }}">{{ __('admin.queues.add_top') }}</a>
    </div>
    @error('queue')<div class="alert alert-error">{{ $message }}</div>@enderror

    <p class="muted small">
        {{ __('admin.queues.summary', $stats) }}
        {{ __('admin.queues.tree_hint') }}
    </p>

    {{-- Nested lists: connector lines come from CSS, collapsing from <details>. --}}
    <p class="muted small" data-queue-dnd-hint hidden>{{ __('admin.queues.dnd_hint') }}</p>
    <div class="alert alert-error" data-queue-dnd-error role="alert" hidden></div>

    <ul class="queue-tree" role="tree" aria-label="{{ __('admin.nav.queues') }}"
        data-queue-tree data-move-url="{{ route('admin.queues.move', ['queue' => '__ID__']) }}">
        @foreach ($children->get(0, []) as $queue)
            @include('admin.queues._node', ['queue' => $queue])
        @endforeach
    </ul>
@endsection
