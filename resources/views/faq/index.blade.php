@extends('layouts.base')

@section('title', __('faq.title'))
@section('container-class', 'container-wide')

@section('content')
    <div class="page-head">
        <h1>📚 {{ __('faq.title') }}</h1>
        @can('faq:write')
            <span class="row-actions">
                <a class="btn btn-secondary" href="{{ route('faq.categories') }}">{{ __('faq.categories') }}</a>
                <a class="btn" href="{{ route('faq.create') }}">＋ {{ __('faq.new') }}</a>
            </span>
        @endcan
    </div>
    <p class="muted small">{{ __('faq.intro') }}</p>

    <form class="toolbar" method="GET" action="{{ route('faq.index') }}">
        <label class="sr-only" for="faq-q">{{ __('faq.search') }}</label>
        <input type="search" id="faq-q" name="q" value="{{ $search }}" placeholder="{{ __('faq.search') }}" class="toolbar-search" autofocus>
        @if ($categoryId)<input type="hidden" name="category" value="{{ $categoryId }}">@endif
        <button class="btn btn-secondary" type="submit">{{ __('faq.search_button') }}</button>
    </form>

    <div class="faq-layout">
        <nav class="faq-categories card" aria-label="{{ __('faq.categories') }}">
            <a href="{{ route('faq.index', array_filter(['q' => $search])) }}" @class(['active' => ! $categoryId])>{{ __('faq.all') }}</a>
            @foreach ($categories as $category)
                <a href="{{ route('faq.index', array_filter(['q' => $search, 'category' => $category->id])) }}" @class(['active' => (string) $categoryId === (string) $category->id])>
                    {{ $category->label() }} <span class="count">{{ $category->articles_count }}</span>
                </a>
            @endforeach
            <a href="{{ route('faq.index', array_filter(['q' => $search, 'category' => 'none'])) }}" @class(['active' => $categoryId === 'none'])>{{ __('faq.uncategorized') }}</a>
        </nav>

        <section>
            @forelse ($articles as $article)
                <a class="card faq-item" href="{{ route('faq.show', $article) }}">
                    <strong>{{ $article->title }}</strong>
                    @unless ($article->published)<span class="role-badge">{{ __('faq.draft') }}</span>@endunless @if ($article->customer_visible)<span class="role-badge">{{ __('faq.for_customers') }}</span>@endif
                    <span class="muted small">{{ $article->category?->label() ?? __('faq.uncategorized') }} · {{ __('faq.updated', ['time' => \App\Support\LocalTime::format($article->updated_at, 'd.m.Y')]) }}</span>
                    <span class="small faq-excerpt">{{ \Illuminate\Support\Str::limit(trim(strip_tags(str_replace(['<br>', '</p>'], ' ', $article->body))), 180) }}</span>
                </a>
            @empty
                <p class="card muted">{{ $search !== '' ? __('faq.no_results', ['q' => $search]) : __('faq.none') }}</p>
            @endforelse
            {{ $articles->links() }}
        </section>
    </div>
@endsection
