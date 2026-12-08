@extends('layouts.base')

@section('title', $article->title)
@section('container-class', 'container-narrow')

@section('content')
    <nav class="breadcrumb"><a href="{{ route('faq.index') }}">📚 {{ __('faq.title') }}</a>
        @if ($article->category) <a href="{{ route('faq.index', ['category' => $article->category->id]) }}">{{ $article->category->label() }}</a>@endif</nav>

    <div class="page-head">
        <h1>{{ $article->title }} @unless ($article->published)<span class="role-badge">{{ __('faq.draft') }}</span>@endunless @if ($article->customer_visible)<span class="role-badge">{{ __('faq.for_customers') }}</span>@endif</h1>
        @can('faq:write')
            <span class="row-actions">
                <a class="btn btn-secondary" href="{{ route('faq.edit', $article) }}">{{ __('faq.edit') }}</a>
                <form method="POST" action="{{ route('faq.destroy', $article) }}" class="inline" data-confirm="{{ __('faq.confirm_delete') }}">
                    @csrf @method('DELETE')
                    <button class="btn btn-danger" type="submit">{{ __('faq.delete') }}</button>
                </form>
            </span>
        @endcan
    </div>

    {{-- Sanitized when saved (same rules as mail HTML). --}}
    <article class="card faq-body">{!! $article->body !!}</article>

    <p class="muted small">
        @if ($article->keywords){{ __('faq.keywords') }}: {{ $article->keywords }} · @endif
        {{ __('faq.changed_by', ['name' => $article->editor?->name ?? $article->author?->name ?? '–', 'time' => \App\Support\LocalTime::format($article->updated_at)]) }}
        · {{ trans_choice('faq.views', $article->views, ['count' => $article->views]) }}
    </p>
@endsection
