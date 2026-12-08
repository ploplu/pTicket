@extends('layouts.base')

@section('title', __('faq.categories'))
@section('container-class', 'container-narrow')

@section('content')
    <nav class="breadcrumb"><a href="{{ route('faq.index') }}">📚 {{ __('faq.title') }}</a></nav>
    <h1>{{ __('faq.categories') }}</h1>

    @foreach ($categories as $category)
        <form method="POST" action="{{ route('faq.categories.update', $category) }}" class="card faq-category-row">
            @csrf @method('PUT')
            <input type="text" name="icon" value="{{ $category->icon }}" maxlength="8" aria-label="{{ __('admin.icon') }}" class="faq-icon-input">
            <input type="text" name="name" value="{{ $category->name }}" maxlength="80" required aria-label="{{ __('admin.name') }}">
            <input type="number" name="position" value="{{ $category->position }}" min="0" aria-label="{{ __('admin.position') }}" class="faq-pos-input">
            <span class="muted small">{{ trans_choice('faq.articles', $category->articles_count, ['count' => $category->articles_count]) }}</span>
            <button class="btn btn-secondary btn-sm" type="submit">{{ __('admin.save') }}</button>
            <button class="btn-link danger" type="submit" form="delete-category-{{ $category->id }}">{{ __('admin.delete') }}</button>
        </form>
        <form method="POST" action="{{ route('faq.categories.destroy', $category) }}" id="delete-category-{{ $category->id }}" data-confirm="{{ __('faq.confirm_delete_category') }}">
            @csrf @method('DELETE')
        </form>
    @endforeach

    <form method="POST" action="{{ route('faq.categories.store') }}" class="card faq-category-row">
        @csrf
        <input type="text" name="icon" maxlength="8" placeholder="📁" aria-label="{{ __('admin.icon') }}" class="faq-icon-input">
        <input type="text" name="name" maxlength="80" required placeholder="{{ __('faq.new_category') }}" aria-label="{{ __('admin.name') }}">
        <input type="number" name="position" value="{{ ($categories->max('position') ?? 0) + 10 }}" min="0" aria-label="{{ __('admin.position') }}" class="faq-pos-input">
        <button class="btn btn-sm" type="submit">{{ __('admin.add') }}</button>
    </form>
    @if ($errors->category->any())<div class="error">{{ $errors->category->first() }}</div>@endif
@endsection
