@extends('layouts.base')

@section('title', $article->exists ? $article->title : __('faq.new'))
@section('container-class', 'container-narrow')

@section('content')
    <nav class="breadcrumb"><a href="{{ route('faq.index') }}">📚 {{ __('faq.title') }}</a></nav>
    <h1>{{ $article->exists ? __('faq.edit').': '.$article->title : __('faq.new') }}</h1>

    <form method="POST" class="card" action="{{ $article->exists ? route('faq.update', $article) : route('faq.store') }}">
        @csrf
        @if ($article->exists) @method('PUT') @endif

        <x-form.input name="title" :label="__('faq.article_title')" :value="$article->title" required maxlength="200" />
        <div class="grid-2">
            <x-form.select name="faq_category_id" :label="__('faq.category')" :value="$article->faq_category_id" :placeholder="__('faq.uncategorized')"
                           :options="$categories->mapWithKeys(fn ($c) => [$c->id => $c->label()])->all()" />
            <x-form.input name="keywords" :label="__('faq.keywords')" :value="$article->keywords" maxlength="500" :hint="__('faq.keywords_hint')" />
        </div>
        <div class="field">
            <span class="label">{{ __('faq.text') }}</span>
            @include('tickets._editor', ['id' => 'faq-body', 'format' => 'html', 'editorValue' => $article->body, 'editorRows' => 16])
        </div>
        <x-form.checkbox name="published" :label="__('faq.published')" :checked="$article->exists ? $article->published : true" :hint="__('faq.published_hint')" />
        <x-form.checkbox name="customer_visible" :label="__('faq.customer_visible')" :checked="(bool) $article->customer_visible" :hint="__('faq.customer_visible_hint')" />

        <div class="actions">
            <a class="btn btn-secondary" href="{{ $article->exists ? route('faq.show', $article) : route('faq.index') }}">{{ __('admin.cancel') }}</a>
            <button class="btn" type="submit">{{ __('admin.save') }}</button>
        </div>
    </form>
@endsection
